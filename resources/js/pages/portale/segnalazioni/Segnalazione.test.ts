// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La scheda della segnalazione (compito 2 «Com'è andata», compito 5 tutto il resto; bozza delle segnalazioni, scena 3):
 * `resources/js/pages/portale/segnalazioni/Segnalazione.vue`, con `components/portale/segnalazioni/ComEAndata.vue` (del
 * compito 2, com'è), `CheCosaSuccede.vue`, `CommentiDellaSegnalazione.vue`, `AggiungiFoto.vue` e `AChePuntoE.vue`.
 *
 * Props di `PaginaSegnalazione`. Layout `PortaleLayout` con `conteggi` e `nomePalazzo`; `Head` con il titolo.
 * Dalla decisione 1533 nella forma della pagina dello studio: in alto `[data-riga="intestazione"]` col ritorno all'elenco, «Modifica»
 * e «Guida»; il titolo, chi e quando, lo stato e la descrizione nella scheda `[data-riquadro="testo"]`; sotto le linguette
 * `[data-riga="commenti-file"]` («I commenti» e «Foto e documenti», che è `FileDellaSegnalazione.vue` in `[data-pannello="file"]`);
 * a destra «A che punto è» e «Com'è andata». Quello che segue descrive com'era prima, per le parti che sono rimaste uguali.
 * - `[data-riga="intestazione"]`: `IntestazionePortale` con il titolo; accanto il badge dello stato `[data-stato-segnalazione]`;
 *   il sottotitolo: chi e quando (`com_e_andata.segnalata_da_te`, `segnalazioni.scheda.segnalata_da` con il nome, o
 *   `com_e_andata.segnalata_il`), il luogo breve, chi la vede (`segnalazioni.scheda.chi_la_vede.<chi>`), separati da ` · `;
 *   nei pulsanti il `Link` `[data-azione="elenco"]` a `elenco_href` con la freccia e «Segnalazioni», e il `Link`
 *   `[data-azione="modifica"]` solo con `modifica_href`, tutti e due larghi al telefono; «Guida» apre `GuidaDellaSegnalazione`.
 * - `[data-riga="corpo"]`: `grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] lg:items-start`; a sinistra
 *   `[data-colonna="sinistra"]` «Che cosa succede» e «I commenti»; a destra `[data-colonna="destra"]` «A che punto è» e
 *   «Com'è andata». Al telefono una colonna sola, in quest'ordine.
 * - «Che cosa succede» `[data-riquadro="che-cosa"]`: il titolo, la riga (`che_cosa_testo`, o `che_cosa_testo_altri`), la
 *   descrizione con gli a capo (`whitespace-pre-line`). Giro di correzioni 1 (decisione 703, bozza scene 3 e 3b): **le immagini**
 *   in `[data-foto-elenco]` su tre colonne, ognuna in `[data-foto-voce="<id>"]`: un `<a>` `[data-foto="<id>"]` al file
 *   (`target="_blank"`) con l'immagine piccola e, se non è ancora approvata, il badge `[data-foto-in-attesa]`; sotto, per i tuoi
 *   file con `elimina_url`, «Elimina». **I documenti** (i PDF) in `[data-documenti]`, una riga `[data-documento="<id>"]`: l'icona,
 *   il nome, `[data-campo="dettaglio"]` (`documento_tuo` o `documento` con il giorno), il badge `[data-documento-in-attesa]`, «Apri»
 *   (`a[data-azione="apri-documento"]`, `target="_blank"`) ed «Elimina» per i tuoi. «Elimina» di un file chiede conferma nella
 *   finestra (giro di correzioni 2, decisione 706: `FinestraConfermaEliminazione.vue`, `[data-finestra="conferma-elimina-file"]`) e
 *   poi chiama `eliminaIlFile`. **In fondo** `[data-aggiungi]` (`AggiungiFoto.vue`, solo con
 *   `aggiungi_foto`): «Scatta una foto» (`label[data-azione="scatta"]`, la fotocamera, **solo sugli schermi a tocco**:
 *   `hidden pointer-coarse:inline-flex`), «Aggiungi foto o documenti» (`label[data-azione="aggiungi-file"]`, immagini e PDF) e
 *   `[data-campo="ancora"]`; i file scelti vanno a `aggiungiLeFoto`, al massimo le rimaste. Non più nel modulo dei commenti.
 *   Un file che pesa troppo o di un altro tipo non parte: sotto, `[role="alert"] [data-errore="file"]` dice quale e perché (Coda 1238).
 * - «I commenti» `[data-riquadro="commenti"]`, solo se `commenti` c'è: il titolo, la riga con il numero dei pubblicati; un
 *   commento per `[data-commento="<id>"]`: la sigla nel tondo `[data-sigla]`, chi (`[data-campo="autore"]`: «Lo studio» per
 *   lo studio), la scala e il giorno (`[data-campo="quando"]`), il testo; un tuo commento in attesa ha il badge
 *   `[data-commento-in-attesa]`; un tuo commento con `elimina_url` ha «Elimina», che chiede conferma nella riga stessa
 *   (giro di correzioni 2: la finestra `[data-finestra="conferma-elimina-commento"]`) e poi chiama `eliminaIlCommento`; un tuo commento con `modifica_url` ha «Modifica» (giro di correzioni 1,
 *   decisione 702): il testo diventa `textarea[data-campo="testo-modificato"]` nella riga, con «Salva» (nero, spento se il testo è
 *   vuoto o uguale a prima) e «Annulla»; «Salva» chiama `modificaIlCommento`. In fondo `[data-modulo="commento"]`: con `manda_url` il campo
 *   `textarea[data-campo="commento"]` e «Manda» (nero, spento finché il campo è vuoto o la richiesta è in corso), che chiama
 *   `mandaIlCommento` e al successo svuota il campo; con i commenti moderati la riga `[data-campo="moderati"]`; con i
 *   commenti chiusi la frase `[data-campo="chiusi"]`.
 * - «A che punto è» `[data-riquadro="a-che-punto"]`: il titolo, la riga, «Stato» con il badge, «Seguita da» con
 *   `seguita_valore` (solo se c'è), «Prossimo passo» con `testoDelProssimo` (solo se c'è).
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { paginaDellaSegnalazione } from '@/lib/portale/casiDiProva';
import type { PaginaSegnalazione } from '@/types/portale';

const richieste = vi.hoisted(() => ({ commento: vi.fn(), elimina: vi.fn(), foto: vi.fn(), modifica: vi.fn(), eliminaFile: vi.fn(), prepara: vi.fn() }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', props: ['title'], template: '<div data-head :data-titolo="title" />' },
    Link: { name: 'Link', props: ['href', 'prefetch', 'method', 'as'], template: '<a data-link :href="href"><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, name: 'Mario Rossi', email: 'mario.rossi@example.it', roles: ['utente'], permissions: [] } }, errors: {} }, url: '/user/segnalazioni/990933' }),
}));
vi.mock('@/layouts/PortaleLayout.vue', () => ({
    default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout><slot /></div>' },
}));
vi.mock('@/components/portale/segnalazioni/GuidaDellaSegnalazione.vue', () => ({
    default: { name: 'GuidaDellaSegnalazione', props: ['open'], emits: ['update:open'], template: '<div data-guida-finta />' },
}));
vi.mock('@/lib/portale/segnalazioni', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/portale/segnalazioni')>()),
    mandaIlCommento: richieste.commento,
    eliminaIlCommento: richieste.elimina,
    aggiungiLeFoto: richieste.foto,
    modificaIlCommento: richieste.modifica,
    eliminaIlFile: richieste.eliminaFile,
}));
// jsdom non apre le immagini: `preparaImmagine()` è finta; che cosa fa davvero lo prova `resources/js/lib/allegati/preparaImmagine.test.ts`.
vi.mock('@/lib/allegati/preparaImmagine', () => ({ preparaImmagine: richieste.prepara }));
const rotta = vi.fn((nome?: string) => (nome === undefined ? { has: () => true, current: () => false } : `/${nome}`));
(globalThis as Record<string, unknown>).route = rotta;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Segnalazione = (await import('./Segnalazione.vue')).default;
const { classiDelBadge } = await import('@/lib/portale/casa');
const { testoDelProssimo } = await import('@/lib/portale/segnalazioni');
const { TONI_PRIORITA_DEL_LAVORO, TONI_STATO_DEL_LAVORO } = await import('@/lib/cardElenco');
const { CLASSE_PULSANTE_CHIARO } = await import('@/lib/portale/elenco');

const monta = (props: PaginaSegnalazione) => mount(Segnalazione, { props: props as never, global: { mocks: { route: rotta } }, attachTo: document.body });
const conLeClassi = (e: { classes: () => string[] }, classi: string) => classi.split(/\s+/).every((c) => e.classes().includes(c));
const nero = (e: { classes: () => string[] }) => e.classes().some((c) => /^bg-(primary|slate-900|foreground)$/.test(c));
/** I pezzi della riga sotto il titolo (chi e quando, dove, chi la vede), senza i puntini. */
const pezzi = (scheda: { findAll: (s: string) => { text: () => string }[] }) =>
    scheda.findAll('[data-campo="meta"] > span:not([aria-hidden])').map((p) => p.text());
const precede = (a: Element, b: Element) => Boolean(a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING);
const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};
const nelCorpo = (s: string) => document.body.querySelector(s) as HTMLElement | null;
const sceglieIFile = async (input: HTMLInputElement, file: File[]) => {
    Object.defineProperty(input, 'files', { value: file, configurable: true });
    input.dispatchEvent(new Event('change'));
    await flushPromises();
};

beforeEach(() => {
    richieste.commento.mockReset();
    richieste.elimina.mockReset();
    richieste.foto.mockReset();
    richieste.modifica.mockReset();
    richieste.eliminaFile.mockReset();
    richieste.prepara.mockReset().mockImplementation(async (f: File) => f);
});
afterEach(() => {
    document.body.innerHTML = '';
});

describe('in alto e la scheda del testo (decisione 1533)', () => {
    test('il titolo dentro la scheda, il badge dello stato come nell\'elenco, chi l\'ha segnalata, dove e chi la vede; il telaio con il palazzo', async () => {
        const w = monta(paginaDellaSegnalazione(990933));
        const scheda = w.find('[data-riquadro="testo"]');

        expect(scheda.find('h1[data-campo="titolo"]').text()).toBe('Il portone non chiude');
        expect(w.find('[data-head]').attributes('data-titolo')).toBe('Il portone non chiude');
        const badge = scheda.find('[data-badge="stato"]');
        expect(badge.text()).toBe('portale.segnalazioni.stati.in_lavorazione');
        expect(conLeClassi(badge, TONI_STATO_DEL_LAVORO.in_lavorazione.classi)).toBe(true);
        expect(badge.find('span.rounded-full').classes()).toContain(TONI_STATO_DEL_LAVORO.in_lavorazione.pallino);
        expect(pezzi(scheda)).toEqual([
            'portale.com_e_andata.segnalata_da_te {"giorno":"03/11/2026"}',
            'portale.segnalazioni.dove_breve.ingresso',
            'portale.segnalazioni.scheda.chi_la_vede.palazzo',
        ]);
        expect(w.findComponent({ name: 'PortaleLayout' }).props('nomePalazzo')).toBe('Condominio Via Roma 12');
        expect(w.findComponent({ name: 'PortaleLayout' }).props('conteggi')).toEqual({ assemblee: 1, documenti: 4 });
        await w.find('[data-riga="intestazione"] [data-azione="guida"]').trigger('click');
        expect(w.findComponent({ name: 'GuidaDellaSegnalazione' }).props('open')).toBe(true);
    });

    test('«Segnalazioni» torna all\'elenco, piccolo e chiaro; «Modifica» solo con la pagina per farlo', () => {
        const w = monta(paginaDellaSegnalazione(990933));
        const elenco = w.find('[data-riga="intestazione"] [data-azione="elenco"]');

        expect(elenco.attributes('data-link')).toBeDefined();
        expect(elenco.attributes('href')).toBe('/user/segnalazioni?condominio=6');
        expect(elenco.text()).toBe('portale.segnalazioni.titolo');
        expect(elenco.find('svg').exists()).toBe(true);
        expect(conLeClassi(elenco, CLASSE_PULSANTE_CHIARO)).toBe(true);
        expect(w.find('[data-azione="modifica"]').exists()).toBe(false);

        const pagina = paginaDellaSegnalazione(990933);
        pagina.segnalazione.modifica_href = '/user/segnalazioni/990933/edit';
        const modifica = monta(pagina).find('[data-riga="intestazione"] [data-azione="modifica"]');
        expect(modifica.attributes('href')).toBe('/user/segnalazioni/990933/edit');
        expect(modifica.text()).toBe('portale.segnalazioni.scheda.modifica');
        expect(conLeClassi(modifica, CLASSE_PULSANTE_CHIARO)).toBe(true);
    });

    test('degli altri: il nome di chi l\'ha fatta, o «Segnalata il …» se lo studio non lo mostra; senza luogo niente luogo', () => {
        const meta = (id: number, caso?: string) => pezzi(monta(paginaDellaSegnalazione(id, caso as never)).find('[data-riquadro="testo"]'));

        expect(meta(990938).slice(0, 2)).toEqual(['portale.segnalazioni.scheda.segnalata_da {"nome":"Lucia Bianchi","giorno":"19/11/2026"}', 'portale.segnalazioni.dove_breve.ingresso']);
        expect(meta(990941)[0]).toBe('portale.com_e_andata.segnalata_il {"giorno":"21/11/2026"}');
        expect(meta(990931, 'scaduto')).toEqual(['portale.com_e_andata.segnalata_da_te {"giorno":"10/11/2026"}', 'portale.segnalazioni.scheda.chi_la_vede.studio']);
        expect(meta(990937)).toContain('portale.segnalazioni.scheda.chi_la_vede.palazzo_dopo');
    });

    test('la descrizione a paragrafi, lunga si ferma con «Leggi tutto»', async () => {
        const pagina = paginaDellaSegnalazione(990935);
        const w = monta(pagina);
        const descrizione = w.find('[data-riquadro="testo"] [data-campo="descrizione"]');
        const paragrafi = pagina.segnalazione.descrizione.split(/\r?\n\s*\r?\n/).map((p) => p.trim()).filter(Boolean);

        expect(descrizione.findAll('[data-testo] p').map((p) => p.text())).toEqual(paragrafi);
        expect(descrizione.find('[data-testo] p').classes()).toContain('whitespace-pre-line');
        if (pagina.segnalazione.descrizione.trim().length > 280) {
            await descrizione.find('button[data-azione="leggi-tutto"]').trigger('click');
            expect(descrizione.find('button[data-azione="leggi-tutto"]').text()).toBe('portale.dettaglio.leggi_meno');
        } else {
            expect(descrizione.find('button[data-azione="leggi-tutto"]').exists()).toBe(false);
        }
    });
});

describe('il corpo', () => {
    test('due colonne come nello studio: a sinistra il testo e le linguette, a destra a che punto è e com\'è andata', () => {
        const w = monta(paginaDellaSegnalazione(990933));
        const corpo = w.find('[data-riga="corpo"]');

        expect(conLeClassi(corpo, 'grid grid-cols-1 items-start gap-4 md:grid-cols-[minmax(0,2fr)_minmax(0,310px)] md:gap-5')).toBe(true);
        const sinistra = corpo.find('[data-colonna="sinistra"]');
        const destra = corpo.find('[data-colonna="destra"]');
        expect(precede(sinistra.element, destra.element)).toBe(true);
        expect(precede(sinistra.find('[data-riquadro="testo"]').element, sinistra.find('[data-riga="commenti-file"]').element)).toBe(true);
        expect(precede(destra.find('[data-riquadro="a-che-punto"]').element, destra.find('[data-riquadro="com-e-andata"]').element)).toBe(true);
        expect(corpo.findAll('[data-riquadro="testo"], [data-riga="commenti-file"], [data-riquadro="a-che-punto"], [data-riquadro="com-e-andata"]').every((r) => conLeClassi(r, 'rounded-xl border shadow-2xs'))).toBe(true);
    });

    test('le linguette «I commenti» e «Foto e documenti» col numero; la prima aperta, l\'altra nascosta ma montata', async () => {
        const w = monta(paginaDellaSegnalazione(990935));
        const parte = w.find('[data-riga="commenti-file"]');
        const linguette = parte.findAll('[role="tab"]');

        expect(linguette.map((l) => l.attributes('data-linguetta'))).toEqual(['commenti', 'file']);
        expect(linguette[0].attributes('aria-selected')).toBe('true');
        expect(linguette[1].text()).toContain('portale.segnalazioni.scheda.file');
        expect(linguette[1].find('[data-numero]').text()).toBe(String(paginaDellaSegnalazione(990935).segnalazione.foto.length));
        expect((parte.find('[data-pannello="file"]').element.parentElement as HTMLElement).style.display).toBe('none');
        await linguette[1].trigger('click');
        expect((parte.find('[data-pannello="file"]').element.parentElement as HTMLElement).style.display).toBe('');
        expect((parte.find('[data-riquadro="commenti"]').element.parentElement as HTMLElement).style.display).toBe('none');

        // Senza commenti la linguetta dei file è la sola, e aperta; senza file e senza «Aggiungi» non c'è.
        const senzaCommenti = paginaDellaSegnalazione(990935);
        senzaCommenti.segnalazione.commenti = null;
        const sola = monta(senzaCommenti).findAll('[role="tab"]');
        expect(sola.map((l) => l.attributes('aria-selected'))).toEqual(['true']);
        const nessuna = paginaDellaSegnalazione(990939);
        nessuna.segnalazione.foto = [];
        expect(monta(nessuna).find('[data-linguetta="file"]').exists()).toBe(false);
    });
});

describe('le foto e i documenti, nella loro linguetta', () => {
    test('le immagini come le miniature dello studio, su due o tre colonne, come collegamenti al file (1534)', () => {
        const pagina = paginaDellaSegnalazione(990935);
        const card = monta(pagina).find('[data-pannello="file"]');

        expect(conLeClassi(card.find('[data-foto-elenco]'), 'grid grid-cols-2 sm:grid-cols-3')).toBe(true);
        // Solo le immagini nella griglia: il PDF sta fra i documenti.
        expect(card.findAll('[data-foto-elenco] [data-foto]').map((f) => f.attributes('data-foto'))).toEqual(['991203', '991204']);
        for (const id of ['991203', '991204']) {
            const dati = pagina.segnalazione.foto.find((f) => String(f.id) === id)!;
            const f = card.find(`[data-foto-voce="${id}"] a[data-foto="${id}"]`);
            expect(f.attributes('data-link')).toBeUndefined();
            expect(f.attributes('href')).toBe(dati.apri_url);
            expect(f.attributes('target')).toBe('_blank');
            expect(f.find('img').attributes('src')).toBe(dati.anteprima_url);
            expect(f.find('img').attributes('alt')).toBe(dati.nome);
        }
        expect(card.find('[data-foto="991203"] [data-foto-in-attesa]').exists()).toBe(false);
        const attesa = card.find('[data-foto="991204"] [data-foto-in-attesa]');
        expect(attesa.text()).toBe('portale.segnalazioni.scheda.in_attesa');
        // L'ambra dello studio: il badge sulla foto e la scheda finché lo studio non l'approva.
        expect(conLeClassi(attesa, classiDelBadge('attenzione'))).toBe(true);
        expect(card.find('[data-foto-voce="991204"]').classes()).toContain('bg-amber-50/50');
        expect(card.find('[data-foto-voce="991203"]').classes()).toContain('bg-card');
        // Sotto la foto il nome, chi l'ha caricata, «Apri» e il cestino.
        const voce = card.find('[data-foto-voce="991204"]');
        expect(voce.find('[data-campo="nome"]').text()).toBe('box_parete.jpg');
        expect(voce.find('[data-campo="chi"]').text()).toBe('portale.bacheca.commenti_card.tu');
        expect(voce.find('button[data-azione="apri-foto"]').attributes('aria-haspopup')).toBe('dialog');
        expect(voce.find('button[data-azione="elimina-file"]').text()).toBe('portale.segnalazioni.scheda.elimina');
    });

    test('un clic sulla foto la mostra grande nel visore, come nello studio: frecce, miniature, «Scarica», Esc chiude (1534)', async () => {
        const pagina = paginaDellaSegnalazione(990935);
        const w = monta(pagina);
        const foto = pagina.segnalazione.foto.filter((f) => f.tipo === 'immagine');

        // Con Cmd o Ctrl il file si apre ancora in una scheda nuova: il visore resta chiuso.
        await w.find('a[data-foto="991203"]').trigger('click', { metaKey: true });
        await aspetta();
        expect(nelCorpo('[data-finestra="foto"]')).toBeNull();

        await w.find('a[data-foto="991204"]').trigger('click');
        await aspetta();
        let visore = nelCorpo('[data-finestra="foto"]')!;
        expect(visore.getAttribute('role')).toBe('dialog');
        expect(visore.querySelector('[data-campo="nome"]')!.textContent!.trim()).toBe('box_parete.jpg');
        expect(visore.querySelector('[data-foto-grande]')!.getAttribute('src')).toBe(foto[1].apri_url);
        expect(visore.querySelector('[data-campo="posizione"]')!.textContent).toBe('2 / 2');
        // Non ancora approvata: il badge ambra sul fondo nero.
        expect(visore.querySelector('[data-foto-in-attesa]')!.className).toContain('bg-amber-500/20');
        expect(visore.querySelector('a[data-azione="apri-in-una-scheda"]')!.getAttribute('target')).toBe('_blank');
        expect(visore.querySelectorAll('[data-miniature] [data-miniatura]')).toHaveLength(2);
        expect(visore.querySelector('[data-miniatura="991204"]')!.getAttribute('aria-current')).toBe('true');

        // La freccia avanti dall'ultima torna alla prima; la miniatura sceglie.
        (visore.querySelector('[data-azione="foto-successiva"]') as HTMLElement).click();
        await aspetta();
        visore = nelCorpo('[data-finestra="foto"]')!;
        expect(visore.querySelector('[data-campo="nome"]')!.textContent!.trim()).toBe('box_pavimento.jpg');
        expect(visore.querySelector('[data-foto-in-attesa]')).toBeNull();
        visore.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowLeft', bubbles: true }));
        await aspetta();
        expect(nelCorpo('[data-finestra="foto"] [data-campo="nome"]')!.textContent!.trim()).toBe('box_parete.jpg');
        (nelCorpo('[data-miniatura="991203"]') as HTMLElement).click();
        await aspetta();
        expect(nelCorpo('[data-finestra="foto"] [data-campo="nome"]')!.textContent!.trim()).toBe('box_pavimento.jpg');

        // Esc chiude.
        nelCorpo('[data-finestra="foto"]')!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await aspetta();
        expect(nelCorpo('[data-finestra="foto"]')).toBeNull();

        // «Apri» sotto la foto apre lo stesso visore; la X lo chiude.
        await w.find('[data-foto-voce="991203"] button[data-azione="apri-foto"]').trigger('click');
        await aspetta();
        expect(nelCorpo('[data-finestra="foto"] [data-campo="nome"]')!.textContent!.trim()).toBe('box_pavimento.jpg');
        (nelCorpo('[data-azione="chiudi-foto"]') as HTMLElement).click();
        await aspetta();
        expect(nelCorpo('[data-finestra="foto"]')).toBeNull();
        w.unmount();
    });

    test('i documenti in una lista: il nome, quando l\'hai aggiunto, «Apri» al file; «Elimina» solo sui tuoi', () => {
        const pagina = paginaDellaSegnalazione(990935);
        const riga = monta(pagina).find('[data-pannello="file"] [data-documenti] [data-documento="991212"]');

        expect(riga.find('svg').exists()).toBe(true);
        expect(riga.find('[data-campo="nome"]').text()).toBe('preventivo_idraulico.pdf');
        expect(riga.find('[data-campo="dettaglio"]').text()).toBe('portale.segnalazioni.scheda.documento_tuo {"giorno":"20/11"}');
        const apri = riga.find('a[data-azione="apri-documento"]');
        expect(apri.text()).toBe('portale.segnalazioni.scheda.apri');
        expect(apri.attributes('href')).toBe('/user/allegati/991212/apri');
        expect(apri.attributes('target')).toBe('_blank');
        expect(apri.attributes('data-link')).toBeUndefined();
        expect(riga.find('[data-documento-in-attesa]').exists()).toBe(false);
        expect(riga.find('button[data-azione="elimina-file"]').text()).toBe('portale.segnalazioni.scheda.elimina');

        // Degli altri: «aggiunto il …», niente «Elimina»; senza PDF niente lista.
        const altro = monta(paginaDellaSegnalazione(990939)).find('[data-documento="991207"]');
        expect(altro.find('[data-campo="dettaglio"]').text()).toBe('portale.segnalazioni.scheda.documento {"giorno":"12/11"}');
        expect(altro.find('[data-azione="elimina-file"]').exists()).toBe(false);
        expect(monta(paginaDellaSegnalazione(990939)).find('[data-foto-voce="991206"] [data-azione="elimina-file"]').exists()).toBe(false);
        expect(monta(paginaDellaSegnalazione(990933)).find('[data-documenti]').exists()).toBe(false);
        expect(monta(paginaDellaSegnalazione(990937)).find('[data-foto-elenco]').exists()).toBe(false);
    });

    test('«Elimina» di un tuo file chiede conferma in una finestra, con il nome del file; poi manda la richiesta', async () => {
        const w = monta(paginaDellaSegnalazione(990935));

        await w.find('[data-foto-voce="991204"] button[data-azione="elimina-file"]').trigger('click');
        await aspetta();
        expect(richieste.eliminaFile).not.toHaveBeenCalled();
        let finestra = nelCorpo('[data-finestra="conferma-elimina-file"]')!;
        expect(finestra.hasAttribute('data-conferma-file')).toBe(true);
        expect(finestra.classList.contains('top-[8vh]')).toBe(true);
        expect(finestra.textContent).toContain('portale.segnalazioni.scheda.elimina_file_domanda');
        expect(finestra.textContent).toContain('box_parete.jpg');
        (finestra.querySelector('[data-azione="annulla-elimina-file"]') as HTMLElement).click();
        await aspetta();
        expect(nelCorpo('[data-finestra="conferma-elimina-file"]')).toBeNull();
        expect(richieste.eliminaFile).not.toHaveBeenCalled();

        await w.find('[data-documento="991212"] button[data-azione="elimina-file"]').trigger('click');
        await aspetta();
        finestra = nelCorpo('[data-finestra="conferma-elimina-file"]')!;
        expect(finestra.textContent).toContain('preventivo_idraulico.pdf');
        (finestra.querySelector('[data-azione="conferma-elimina-file"]') as HTMLElement).click();
        await aspetta();
        expect(richieste.eliminaFile).toHaveBeenCalledWith('/user/allegati/991212', expect.objectContaining({ onFinish: expect.any(Function) }));
    });

    test('in fondo «Aggiungi foto o documenti»; «Scatta una foto» solo sugli schermi a tocco; quante ne puoi ancora aggiungere', async () => {
        const w = monta(paginaDellaSegnalazione(990933));
        const aggiungi = w.find('[data-pannello="file"] [data-aggiungi]');

        expect(conLeClassi(aggiungi, 'flex flex-col sm:flex-row')).toBe(true);
        const scatta = aggiungi.find('label[data-azione="scatta"]');
        expect(scatta.text()).toContain('portale.segnalazioni.scheda.scatta');
        expect(conLeClassi(scatta, 'hidden pointer-coarse:inline-flex w-full sm:w-auto')).toBe(true);
        const camera = scatta.find('input[type="file"]');
        expect(camera.attributes('accept')).toBe('image/*');
        expect(camera.attributes('capture')).toBe('environment');
        const file = aggiungi.find('label[data-azione="aggiungi-file"]');
        expect(file.text()).toContain('portale.segnalazioni.scheda.aggiungi_file');
        expect(file.find('svg').exists()).toBe(true);
        expect(conLeClassi(file, 'w-full sm:w-auto')).toBe(true);
        expect(file.classes()).not.toContain('hidden');
        const galleria = file.find('input[type="file"]');
        expect(galleria.attributes('accept')).toBe('image/*,application/pdf');
        expect(galleria.attributes('multiple')).toBeDefined();
        expect(galleria.attributes('capture')).toBeUndefined();
        expect(aggiungi.find('[data-campo="ancora"]').text()).toBe('portale.segnalazioni.scheda.ancora {"rimaste":3,"limite":"10 MB"}');

        const scelti = ['a', 'b', 'c', 'd'].map((n) => new File(['x'], `${n}.jpg`, { type: 'image/jpeg' }));
        await sceglieIFile(galleria.element as HTMLInputElement, scelti);
        expect(richieste.foto).toHaveBeenCalledTimes(1);
        expect(richieste.foto.mock.calls[0][0]).toBe('/user/segnalazioni/990933/allegati');
        expect(richieste.foto.mock.calls[0][1].map((f: File) => f.name)).toEqual(['a.jpg', 'b.jpg', 'c.jpg']);
        // Mentre la richiesta è in corso, un'altra scelta non parte; finita la richiesta, la fotocamera manda la sua foto.
        await sceglieIFile(camera.element as HTMLInputElement, [new File(['x'], 'scatto.jpg', { type: 'image/jpeg' })]);
        expect(richieste.foto).toHaveBeenCalledTimes(1);
        richieste.foto.mock.calls[0][2]?.onFinish?.();
        await flushPromises();
        await sceglieIFile(camera.element as HTMLInputElement, [new File(['x'], 'scatto.jpg', { type: 'image/jpeg' })]);
        expect(richieste.foto).toHaveBeenCalledTimes(2);
        expect(richieste.foto.mock.calls[1][1].map((f: File) => f.name)).toEqual(['scatto.jpg']);
    });

    describe('un file che non si può aggiungere (Coda 1238)', () => {
        const pesante = (nome: string, mega: number, tipo = 'application/pdf') => {
            const f = new File(['x'], nome, { type: tipo });
            Object.defineProperty(f, 'size', { value: mega * 1024 * 1024 });

            return f;
        };
        const conLeRegole = (id = 990933) => {
            const pagina = paginaDellaSegnalazione(id);
            Object.assign(pagina.segnalazione.aggiungi_foto!, { limite: '20 MB', limite_byte: 20 * 1024 * 1024, formati: ['jpg', 'jpeg', 'png', 'webp', 'pdf'] });

            return pagina;
        };
        const galleria = (w: ReturnType<typeof monta>) => w.find('label[data-azione="aggiungi-file"] input[type="file"]').element as HTMLInputElement;
        const frasi = (w: ReturnType<typeof monta>) => w.findAll('[data-pannello="file"] [role="alert"] [data-errore="file"]').map((e) => e.text());

        test('Giulia sceglie un PDF da 22 MB e un .txt: non parte niente, e sotto il pulsante c\'è il perché di ognuno', async () => {
            const w = monta(conLeRegole());
            expect(frasi(w)).toEqual([]);
            await sceglieIFile(galleria(w), [pesante('verbale.pdf', 22), new File(['x'], 'note.txt', { type: 'text/plain' })]);

            expect(richieste.foto).not.toHaveBeenCalled();
            expect(frasi(w)).toEqual([
                'portale.segnalazioni.scheda.file_troppo_grande {"nome":"verbale.pdf","peso":"22 MB","limite":"20 MB"}',
                'portale.segnalazioni.scheda.file_di_un_altro_tipo {"nome":"note.txt"}',
            ]);
            expect(precede(w.find('[data-aggiungi]').element, w.find('[data-pannello="file"] [role="alert"]').element)).toBe(true);
        });

        test('un PDF che supera il limite di pochi byte: il peso scritto è più del limite', async () => {
            const w = monta(conLeRegole());
            await sceglieIFile(galleria(w), [pesante('verbale.pdf', 20.0001)]);
            expect(frasi(w)).toEqual(['portale.segnalazioni.scheda.file_troppo_grande {"nome":"verbale.pdf","peso":"20,1 MB","limite":"20 MB"}']);
        });

        test('le foto scelte insieme partono lo stesso; la scelta dopo toglie la frase', async () => {
            const w = monta(conLeRegole());
            await sceglieIFile(galleria(w), [pesante('verbale.pdf', 22), pesante('MACCHIA.JPG', 20, 'image/jpeg')]);

            expect(richieste.foto.mock.calls[0][1].map((f: File) => f.name)).toEqual(['MACCHIA.JPG']);
            expect(frasi(w)).toHaveLength(1);
            richieste.foto.mock.calls[0][2]?.onFinish?.();
            await flushPromises();
            await sceglieIFile(galleria(w), [new File(['x'], 'parete.png', { type: 'image/png' })]);
            expect(richieste.foto).toHaveBeenCalledTimes(2);
            expect(frasi(w)).toEqual([]);
        });

        test('un rifiuto del server si legge nello stesso posto; più file dei posti rimasti: la frase dice quanti ne ha presi', async () => {
            const w = monta(conLeRegole());
            await sceglieIFile(galleria(w), [new File(['x'], 'finta.pdf', { type: 'application/pdf' })]);
            richieste.foto.mock.calls[0][2]?.onError?.({ 'allegati.0': 'Il file non è un PDF.' });
            richieste.foto.mock.calls[0][2]?.onFinish?.();
            await flushPromises();
            expect(frasi(w)).toEqual(['Il file non è un PDF.']);

            await sceglieIFile(galleria(w), ['a', 'b', 'c', 'd'].map((n) => new File(['x'], `${n}.jpg`, { type: 'image/jpeg' })));
            expect(richieste.foto.mock.calls[1][1]).toHaveLength(3);
            expect(frasi(w)).toEqual(['portale.segnalazioni.finestra.troppe {"massimo":3}']);
        });

        test('le foto si rimpiccioliscono prima di partire, e il peso si guarda dopo: una foto da 22 MB ridotta parte (Coda 1269)', async () => {
            richieste.prepara.mockImplementation(async (f: File, { scattata }: { scattata: boolean }) =>
                f.type === 'application/pdf' ? f : new File(['r'], scattata ? 'foto-20261223-093005.jpg' : f.name, { type: f.type }));
            const w = monta(conLeRegole());
            await sceglieIFile(galleria(w), [pesante('ascensore.jpg', 22, 'image/jpeg'), pesante('verbale.pdf', 22), new File(['x'], 'note.txt', { type: 'text/plain' })]);
            // Il .txt si scarta senza aprirlo.
            expect(richieste.prepara.mock.calls.map(([f, o]) => [(f as File).name, o])).toEqual([['ascensore.jpg', { scattata: false }], ['verbale.pdf', { scattata: false }]]);
            const partite = richieste.foto.mock.calls[0][1] as File[];
            expect(partite.map((f) => f.name)).toEqual(['ascensore.jpg']);
            expect(await partite[0].text()).toBe('r');
            expect(frasi(w)).toHaveLength(2);
            richieste.foto.mock.calls[0][2]?.onFinish?.();
            await flushPromises();

            const camera = w.find('label[data-azione="scatta"] input[type="file"]').element as HTMLInputElement;
            await sceglieIFile(camera, [new File(['x'], 'image.jpg', { type: 'image/jpeg' })]);
            expect((richieste.foto.mock.calls[1][1] as File[]).map((f) => f.name)).toEqual(['foto-20261223-093005.jpg']);
        });

        test('oltre i posti rimasti le foto non si aprono nemmeno; intanto i pulsanti aspettano', async () => {
            const w = monta(conLeRegole());
            const cinque = ['a', 'b', 'c', 'd', 'e'].map((n) => new File(['x'], `${n}.jpg`, { type: 'image/jpeg' }));
            const scelta = sceglieIFile(galleria(w), cinque);
            await w.vm.$nextTick();
            expect(w.find('label[data-azione="aggiungi-file"]').classes()).toContain('pointer-events-none');
            await scelta;
            expect(richieste.prepara).toHaveBeenCalledTimes(3);
            expect(richieste.foto.mock.calls[0][1]).toHaveLength(3);
            expect(frasi(w)).toEqual(['portale.segnalazioni.finestra.troppe {"massimo":3}']);
        });

        test('una foto grande oltre i posti rimasti è di troppo, non «troppo grande»', async () => {
            const w = monta(conLeRegole());
            await sceglieIFile(galleria(w), ['a', 'b', 'c', 'd'].map((n) => (n === 'd' ? pesante('d.jpg', 22, 'image/jpeg') : new File(['x'], `${n}.jpg`, { type: 'image/jpeg' }))));
            expect(frasi(w)).toEqual(['portale.segnalazioni.finestra.troppe {"massimo":3}']);
        });

        test('quando con le foto buone i posti finiscono, la frase resta', async () => {
            const w = monta(conLeRegole());
            await sceglieIFile(galleria(w), [pesante('verbale.pdf', 22), new File(['x'], 'a.jpg', { type: 'image/jpeg' })]);
            const dopo = conLeRegole();
            dopo.segnalazione.aggiungi_foto = null;
            await w.setProps(dopo as never);

            expect(w.find('[data-aggiungi]').exists()).toBe(false);
            expect(frasi(w)).toHaveLength(1);
        });
    });

    test('niente «Aggiungi» nel modulo dei commenti, né senza `aggiungi_foto`; e c\'è anche senza i commenti', () => {
        expect(monta(paginaDellaSegnalazione(990933)).find('[data-riquadro="commenti"] [data-aggiungi], [data-riquadro="commenti"] input[type="file"]').exists()).toBe(false);
        expect(monta(paginaDellaSegnalazione(990939)).find('[data-aggiungi]').exists()).toBe(false);
        const pagina = paginaDellaSegnalazione(990933);
        pagina.segnalazione.commenti = null;
        expect(monta(pagina).find('[data-pannello="file"] [data-aggiungi]').exists()).toBe(true);
    });

    test('senza file la riga che lo dice, sopra «Aggiungi»', () => {
        const pagina = paginaDellaSegnalazione(990933);
        pagina.segnalazione.foto = [];
        const parte = monta(pagina).find('[data-pannello="file"]');
        expect(parte.find('[data-campo="nessun-file"]').text()).toBe('portale.segnalazioni.scheda.nessun_file');
        expect(precede(parte.find('[data-campo="nessun-file"]').element, parte.find('[data-aggiungi]').element)).toBe(true);
    });
});

describe('«I commenti»', () => {
    test('il titolo con il numero dei pubblicati; lo studio senza nome, gli altri con la sigla, la scala e il giorno', () => {
        const card = monta(paginaDellaSegnalazione(990933)).find('[data-riquadro="commenti"]');

        // Nella linguetta (decisione 1533): niente cornice né testata a vista, il titolo solo per chi legge con la voce; il numero lo dice la linguetta.
        expect(card.find('h3').classes()).toEqual(['sr-only']);
        expect(card.find('h3').text()).toBe('portale.segnalazioni.scheda.commenti');
        expect(card.classes()).not.toContain('border');
        expect(monta(paginaDellaSegnalazione(990933)).find('[data-linguetta="commenti"] [data-numero]').text()).toBe('2');
        const commenti = card.findAll('[data-commento]');
        expect(commenti.map((c) => c.attributes('data-commento'))).toEqual(['991001', '991002']);
        expect(commenti[0].find('[data-sigla]').text()).toBe('portale.segnalazioni.scheda.sigla_studio');
        expect(commenti[0].find('[data-campo="autore"]').text()).toBe('portale.segnalazioni.scheda.lo_studio');
        expect(commenti[0].find('[data-campo="quando"]').text()).toBe('05/11');
        expect(commenti[1].find('[data-sigla]').text()).toBe('LB');
        expect(conLeClassi(commenti[1].find('[data-sigla]'), 'rounded-full')).toBe(true);
        expect(commenti[1].find('[data-campo="autore"]').text()).toBe('Lucia Bianchi');
        expect(commenti[1].find('[data-campo="quando"]').text()).toBe('scala A · 06/11');
        expect(commenti[1].find('[data-campo="testo"]').text()).toBe('Confermo, anche ieri sera era aperto.');
        expect(card.find('[data-azione="elimina"]').exists()).toBe(false);
    });

    test('il tuo commento dice «Tu», con la tua sigla, come sotto una comunicazione; il vicino il nome, lo studio «Lo studio» (Coda 1268)', () => {
        const pagina = paginaDellaSegnalazione(990933);
        const elenco = pagina.segnalazione.commenti!.elenco;
        elenco.push({ ...elenco[1], id: 991003, autore: 'Mario Rossi', tuo: true, testo: 'Stamattina non si chiudeva.' });
        const commenti = monta(pagina).findAll('[data-riquadro="commenti"] [data-commento]');
        expect(commenti.map((c) => c.find('[data-campo="autore"]').text())).toEqual([
            'portale.segnalazioni.scheda.lo_studio', 'Lucia Bianchi', 'portale.segnalazioni.scheda.tu']);
        expect(commenti[2].find('[data-sigla]').text()).toBe('MR');
    });

    test('un tuo commento in attesa ha il badge e si può eliminare, dopo la conferma in una finestra con il testo', async () => {
        const w = monta(paginaDellaSegnalazione(990937));
        const card = w.find('[data-riquadro="commenti"]');
        expect(w.find('[data-linguetta="commenti"] [data-numero]').text()).toBe(String(paginaDellaSegnalazione(990937).segnalazione.commenti!.elenco.length));
        const mio = card.find('[data-commento="991005"]');
        const attesa = mio.find('[data-commento-in-attesa]');
        expect(attesa.text()).toBe('portale.segnalazioni.scheda.in_attesa');
        // L'ambra di «In attesa» dei commenti dello studio, nel badge e nella nuvoletta tratteggiata (Vincenzo, 19/12).
        expect(conLeClassi(attesa, classiDelBadge('attenzione'))).toBe(true);
        expect(mio.find('[data-corpo-commento]').classes()).toContain('border-dashed');

        const elimina = mio.find('button[data-azione="elimina"]');
        expect(elimina.text()).toBe('portale.segnalazioni.scheda.elimina');
        expect(elimina.attributes('type')).toBe('button');
        await elimina.trigger('click');
        await aspetta();
        expect(richieste.elimina).not.toHaveBeenCalled();
        let finestra = nelCorpo('[data-finestra="conferma-elimina-commento"]')!;
        expect(finestra.hasAttribute('data-conferma')).toBe(true);
        expect(finestra.textContent).toContain('portale.segnalazioni.scheda.elimina_domanda');
        expect(finestra.textContent).toContain('Anche quella vicino alla porta del cortile non si accende.');
        (finestra.querySelector('[data-azione="annulla-elimina"]') as HTMLElement).click();
        await aspetta();
        expect(nelCorpo('[data-finestra="conferma-elimina-commento"]')).toBeNull();

        await w.find('[data-commento="991005"] [data-azione="elimina"]').trigger('click');
        await aspetta();
        finestra = nelCorpo('[data-finestra="conferma-elimina-commento"]')!;
        (finestra.querySelector('[data-azione="conferma-elimina"]') as HTMLElement).click();
        await aspetta();
        expect(richieste.elimina).toHaveBeenCalledWith('/user/commenti/991005', expect.objectContaining({ onFinish: expect.any(Function) }));
    });

    test('«Manda» è spento con il campo vuoto; manda il testo e, al successo, svuota il campo', async () => {
        const w = monta(paginaDellaSegnalazione(990933));
        const modulo = w.find('[data-riquadro="commenti"] [data-modulo="commento"]');
        expect(modulo.find('textarea').exists()).toBe(false);
        await modulo.find('[data-azione="scrivi-commento"]').trigger('click');
        const campo = modulo.find('textarea[data-campo="commento"]');
        const manda = modulo.find('button[data-azione="manda"]');

        expect(campo.attributes('placeholder')).toBe('portale.segnalazioni.scheda.scrivi');
        expect(manda.text()).toBe('portale.segnalazioni.scheda.manda');
        expect(nero(manda)).toBe(true);
        expect(manda.attributes('disabled')).toBeDefined();
        await campo.setValue('   ');
        expect(manda.attributes('disabled')).toBeDefined();
        await campo.setValue('Grazie, aspetto l\'assemblea.');
        expect(manda.attributes('disabled')).toBeUndefined();
        expect(modulo.find('[data-campo="moderati"]').exists()).toBe(false);

        await manda.trigger('click');
        expect(richieste.commento).toHaveBeenCalledTimes(1);
        const [url, testo, opzioni] = richieste.commento.mock.calls[0];
        expect(url).toBe('/user/segnalazioni/990933/commenti');
        expect(testo).toBe('Grazie, aspetto l\'assemblea.');
        await w.vm.$nextTick();
        expect(w.find('[data-modulo="commento"] button[data-azione="manda"]').attributes('disabled')).toBeDefined();
        opzioni.onSuccess?.();
        opzioni.onFinish?.();
        await flushPromises();
        // Partito il commento, il campo si richiude; riaperto è vuoto.
        expect(w.find('textarea[data-campo="commento"]').exists()).toBe(false);
        await w.find('[data-azione="scrivi-commento"]').trigger('click');
        expect((w.find('textarea[data-campo="commento"]').element as HTMLTextAreaElement).value).toBe('');
    });

    test('un errore del server si legge sotto il campo', async () => {
        const w = monta(paginaDellaSegnalazione(990933));
        await w.find('[data-azione="scrivi-commento"]').trigger('click');
        await w.find('textarea[data-campo="commento"]').setValue('Ancora rotto.');
        await w.find('[data-modulo="commento"] [data-azione="manda"]').trigger('click');
        const opzioni = richieste.commento.mock.calls[0][2];
        opzioni.onError?.({ corpo: 'Il commento non può essere vuoto.' });
        opzioni.onFinish?.();
        await flushPromises();
        expect(w.find('[data-errore="corpo"]').text()).toBe('Il commento non può essere vuoto.');
    });

    test('con i commenti moderati la riga che lo dice; con i commenti chiusi la frase al posto del campo', async () => {
        const moderati = monta(paginaDellaSegnalazione(990937));
        await moderati.find('[data-azione="scrivi-commento"]').trigger('click');
        expect(moderati.find('[data-modulo="commento"] [data-campo="moderati"]').text()).toBe('portale.segnalazioni.scheda.moderati');

        const chiusi = monta(paginaDellaSegnalazione(990934)).find('[data-riquadro="commenti"]');
        expect(chiusi.find('[data-campo="chiusi"]').text()).toBe('portale.segnalazioni.scheda.chiusi');
        expect(chiusi.find('textarea').exists()).toBe(false);
        expect(chiusi.find('[data-azione="manda"]').exists()).toBe(false);
    });

    test('«Modifica» un tuo commento: il testo diventa un campo nella riga, «Salva» manda il testo nuovo', async () => {
        const w = monta(paginaDellaSegnalazione(990935));
        const riga = () => w.find('[data-commento="991004"]');
        expect(w.find('[data-commento="991003"] [data-azione="modifica-commento"]').exists()).toBe(false);

        const modifica = riga().find('button[data-azione="modifica-commento"]');
        expect(modifica.text()).toBe('portale.segnalazioni.scheda.modifica_commento');
        expect(modifica.attributes('type')).toBe('button');
        await modifica.trigger('click');
        const campo = riga().find('textarea[data-campo="testo-modificato"]');
        expect((campo.element as HTMLTextAreaElement).value).toBe('Sì, il box è libero dalle 8:30.');
        expect(riga().find('[data-campo="testo"]').exists()).toBe(false);
        expect(riga().find('[data-azione="modifica-commento"]').exists()).toBe(false);
        const salva = () => riga().find('button[data-azione="salva-commento"]');
        expect(salva().text()).toBe('portale.segnalazioni.scheda.salva');
        expect(nero(salva())).toBe(true);
        expect(salva().attributes('disabled')).toBeDefined();
        await campo.setValue('   ');
        expect(salva().attributes('disabled')).toBeDefined();
        await campo.setValue('Sì, il box è libero dalle 8.');
        expect(salva().attributes('disabled')).toBeUndefined();

        await salva().trigger('click');
        expect(richieste.modifica).toHaveBeenCalledTimes(1);
        const [url, testo, opzioni] = richieste.modifica.mock.calls[0];
        expect(url).toBe('/user/commenti/991004');
        expect(testo).toBe('Sì, il box è libero dalle 8.');
        opzioni.onSuccess?.();
        opzioni.onFinish?.();
        await flushPromises();
        expect(riga().find('textarea[data-campo="testo-modificato"]').exists()).toBe(false);
    });

    test('«Annulla» lascia il testo com\'era; un errore del server si legge nella riga', async () => {
        const w = monta(paginaDellaSegnalazione(990935));
        const riga = () => w.find('[data-commento="991004"]');

        await riga().find('[data-azione="modifica-commento"]').trigger('click');
        await riga().find('textarea[data-campo="testo-modificato"]').setValue('Un altro testo');
        await riga().find('button[data-azione="annulla-modifica"]').trigger('click');
        expect(richieste.modifica).not.toHaveBeenCalled();
        expect(riga().find('[data-campo="testo"]').text()).toBe('Sì, il box è libero dalle 8:30.');

        await riga().find('[data-azione="modifica-commento"]').trigger('click');
        expect((riga().find('textarea[data-campo="testo-modificato"]').element as HTMLTextAreaElement).value).toBe('Sì, il box è libero dalle 8:30.');
        await riga().find('textarea[data-campo="testo-modificato"]').setValue('Libero dalle 8.');
        await riga().find('[data-azione="salva-commento"]').trigger('click');
        const opzioni = richieste.modifica.mock.calls[0][2];
        opzioni.onError?.({ corpo: 'Il commento non può essere vuoto.' });
        opzioni.onFinish?.();
        await flushPromises();
        expect(riga().find('[data-errore="modifica"]').text()).toBe('Il commento non può essere vuoto.');
        expect(riga().find('textarea[data-campo="testo-modificato"]').exists()).toBe(true);
    });
});

describe('la priorità dello studio (decisione 706)', () => {
    test('nella riga «Priorità» sotto lo stato, con il pallino e la parola; accanto al titolo solo «Urgente»', async () => {
        const alta = monta(paginaDellaSegnalazione(990933));
        const riga = alta.find('[data-riquadro="a-che-punto"] [data-campo="priorita"]');
        expect(alta.find('[data-riquadro="a-che-punto"]').text()).toContain('portale.segnalazioni.scheda.priorita');
        const badge = riga.find('[data-priorita-segnalazione]');
        expect(badge.text()).toBe('portale.segnalazioni.priorita.alta');
        expect(conLeClassi(badge, TONI_PRIORITA_DEL_LAVORO.alta)).toBe(true);
        expect(badge.find('span.rounded-full').exists()).toBe(true);
        expect(precede(alta.find('[data-riquadro="a-che-punto"] [data-campo="stato"]').element, riga.element)).toBe(true);
        expect(alta.find('[data-riquadro="testo"] [data-badge="priorita"]').exists()).toBe(false);

        const urgente = monta(paginaDellaSegnalazione(990935)).find('[data-riquadro="testo"] [data-badge="priorita"]');
        expect(urgente.text()).toBe('portale.segnalazioni.priorita.urgente');
        expect(conLeClassi(urgente, TONI_PRIORITA_DEL_LAVORO.urgente)).toBe(true);
    });
});

describe('«A che punto è»', () => {
    test('lo stato, chi la segue, il prossimo passo', () => {
        const pagina = paginaDellaSegnalazione(990933);
        const card = monta(pagina).find('[data-riquadro="a-che-punto"]');

        expect(card.find('h2').text()).toBe('portale.segnalazioni.scheda.a_che_punto');
        expect(card.find('[data-campo="chi-decide"]').text()).toBe('portale.segnalazioni.scheda.a_che_punto_testo');
        expect(card.find('[data-campo="stato"] [data-stato-segnalazione]').text()).toBe('portale.segnalazioni.stati.in_lavorazione');
        expect(card.text()).toContain('portale.segnalazioni.scheda.seguita_da');
        expect(card.find('[data-campo="seguita-da"]').text()).toBe('portale.segnalazioni.scheda.seguita_valore {"nome":"Laura"}');
        expect(card.text()).toContain('portale.segnalazioni.scheda.prossimo');
        expect(card.find('[data-campo="prossimo"]').text()).toBe(testoDelProssimo(pagina.segnalazione.prossimo!, pagina.oggi));
        expect(card.find('[data-campo="stato"]').classes()).not.toContain('justify-end');
        expect(card.find('[data-campo="priorita"]').classes()).not.toContain('justify-end');
        expect(card.find('[data-campo="seguita-da"]').classes()).not.toContain('text-right');
        expect(card.find('[data-campo="prossimo"]').classes()).not.toContain('text-right');
    });

    test('senza chi la segue e senza prossimo passo le due righe non ci sono', () => {
        const card = monta(paginaDellaSegnalazione(990937)).find('[data-riquadro="a-che-punto"]');
        expect(card.find('[data-campo="seguita-da"]').exists()).toBe(false);
        expect(card.text()).not.toContain('portale.segnalazioni.scheda.seguita_da');
        expect(card.find('[data-campo="prossimo"]').exists()).toBe(false);
        expect(card.text()).not.toContain('portale.segnalazioni.scheda.prossimo');
        expect(conLeClassi(card.find('[data-stato-segnalazione]'), TONI_STATO_DEL_LAVORO.aperta.classi)).toBe(true);
    });
});

describe('«Com\'è andata» (compito 2)', () => {
    test('una riga per tappa, dalla più vecchia, con il giorno nel riquadro piccolo', () => {
        const card = monta(paginaDellaSegnalazione(990933)).find('[data-riquadro="com-e-andata"]');

        expect(card.text()).toContain('portale.com_e_andata.titolo');
        expect(card.text()).toContain('portale.com_e_andata.testo');
        const tappe = card.findAll('[data-tappa]');
        expect(tappe.map((t) => t.attributes('data-tappa'))).toEqual(['segnalata', 'presa_in_carico', 'portata_in_assemblea']);
        expect(tappe[0].find('[data-giorno]').text()).toMatch(/^03\s*nov$/);
        expect(tappe[0].text()).toContain('portale.com_e_andata.tappe.segnalata_tua');
        expect(tappe[0].text()).toContain('portale.com_e_andata.foto#2');
    });

    test('portata in assemblea: il punto, l\'assemblea e «Apri l\'assemblea»; tutta la strada fino alla chiusura', () => {
        const tappa = monta(paginaDellaSegnalazione(990933)).find('[data-tappa="portata_in_assemblea"]');
        expect(tappa.text()).toContain('portale.com_e_andata.tappe.portata_in_assemblea {"punto":4}');
        expect(tappa.find('[data-azione="apri-assemblea"]').attributes('href')).toBe('/user/assemblee/990801');

        const card = monta(paginaDellaSegnalazione(990936)).find('[data-riquadro="com-e-andata"]');
        expect(card.findAll('[data-tappa]').map((t) => t.attributes('data-tappa'))).toEqual([
            'segnalata', 'presa_in_carico', 'portata_in_assemblea', 'deliberata', 'lavori_ordinati', 'chiusa',
        ]);
        expect(conLeClassi(card.find('[data-tappa="deliberata"] [data-esito]'), classiDelBadge('positivo'))).toBe(true);
        // Giro di correzioni 2: la nota della delibera sta nella riga sotto il titolo; ogni tappa ha la sua riga.
        expect(card.find('[data-tappa="deliberata"]').text()).toContain('incaricata Serramenti Marino');
        expect(card.find('[data-tappa="deliberata"]').text()).not.toContain('approvata"}, incaricata');
        expect(card.find('[data-tappa="chiusa"]').text()).toContain('portale.com_e_andata.sottotitoli.chiusa');
        expect(monta(paginaDellaSegnalazione(990938)).find('[data-riquadro="com-e-andata"]').text()).toContain('portale.com_e_andata.testo_altri');
    });
});

describe('«Altro»: dove, a parole, sotto il titolo (decisione 1601)', () => {
    const conAltro = (dove_altro: string | null) => {
        const pagina = paginaDellaSegnalazione(990933);
        pagina.segnalazione.dove = 'altro';
        pagina.segnalazione.dove_altro = dove_altro;

        return pezzi(monta(pagina).find('[data-riquadro="testo"]'));
    };

    test('con «Altro» e il testo di Paolo si legge «locale caldaia», fra chi e quando e chi la vede', () => {
        expect(conAltro('locale caldaia')).toEqual([
            'portale.com_e_andata.segnalata_da_te {"giorno":"03/11/2026"}',
            'locale caldaia',
            'portale.segnalazioni.scheda.chi_la_vede.palazzo',
        ]);
    });

    test('con «Altro» senza testo non c\'è il luogo, come prima', () => {
        expect(conAltro(null)).toEqual(['portale.com_e_andata.segnalata_da_te {"giorno":"03/11/2026"}', 'portale.segnalazioni.scheda.chi_la_vede.palazzo']);
        expect(conAltro('  ')).toHaveLength(2);
    });
});
