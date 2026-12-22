// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Le rate della persona per un'unità, rifatte (compito 1, fase 4): `resources/js/components/portale/RateDellUnita.vue`.
 *
 * Riceve `unita` (una `UnitaDellaPersona`). Le celle tengono i nomi di oggi.
 * - La radice è `[data-unita="<id>"]`: una card con il titolo `portale.rate.titolo_unita` e il nome dell'unità.
 * - Una tabella a colonne fisse quando **la card** è larga almeno 56rem (giro di correzioni 1): la radice è un contenitore
 *   (`@container`), e la riga d'intestazione e ogni `[data-rata]` hanno
 *   `@4xl:grid-cols-[minmax(0,1.7fr)_136px_112px_112px_112px_138px_172px]`. Sotto quella larghezza (il telefono, il tablet, un
 *   portatile con il menu di lato) ogni rata è una card: a `md` le colonne fisse non ci stavano e i titoli sparivano; le intestazioni sono Rata, Scadenza, Importo,
 *   Versato, Resta, Stato (`portale.rate.rata`, `scadenza`, `importo`, `versato`, `resta`, `stato`).
 * - Le rate stanno raggruppate per gestione, nell'ordine di `unita.gestioni`: ogni gruppo comincia con la riga
 *   `[data-gestione="<chiave>"]` (il nome, la `nota` se c'è, `transChoice('portale.rate.numero_rate', n)`, il `totale`, e
 *   `portale.rate.l_assemblea` verso `assemblea_href` se c'è); sotto, le righe `[data-rata]` con quella `gestione_chiave`,
 *   nell'ordine ricevuto. In fondo `[data-campo="totali"]` con `portale.rate.totale` e i tre `unita.totali`.
 * - In ogni riga, come oggi: `data-stato`, `[data-campo="titolo"]`, `[data-campo="scadenza"]`, `[data-campo="dovuto"]`,
 *   `[data-campo="versato"]`, `[data-campo="residuo"]` (non per una rata `non_emessa` né `credito`), `[data-campo="credito"]`
 *   solo se maggiore di zero, lo stato in `[data-stato-rata]` con `data-tono`, `[data-campo="ritardo"]` per una rata
 *   scaduta con i giorni, `[data-segnalazione]` per un bonifico segnalato. In più `[data-campo="nota"]` sotto il titolo, se
 *   la rata ha una nota.
 * - Le righe difficili, come nella bozza (scena 3; decisione 688): nella cella dello stato **un badge solo**
 *   (`[data-stato-rata]`). Con `segnalazione` `in_verifica` il badge è `portale.segnalazione.in_verifica` («Bonifico in
 *   verifica», `data-tono="informazione"`, le classi di `classiDelBadge('informazione')`) al posto di quello dello stato, e
 *   sotto il titolo `[data-segnalazione="in_verifica"]` dice `trans('portale.rate.segnalato_il', { giorno })`, con il giorno
 *   (GG/MM) della data di `promemoria.meta.reported_at` (i primi dieci caratteri, senza passare dal fuso), o
 *   `portale.rate.segnalato` senza la data. Con `rifiutata` il badge è `portale.segnalazione.rifiutata` («Da rivedere»,
 *   `data-tono="avviso"`, `classiDelBadge('avviso')`), e sotto il titolo `[data-segnalazione="rifiutata"]`, in arancio
 *   (`data-tono="avviso"`, le classi di `classiDelTesto('avviso')`), dice
 *   `trans('portale.rate.non_accolta', { motivo })` con `promemoria.meta.rejection_reason`, o
 *   `portale.rate.non_accolta_senza_motivo` senza il motivo. La rata scaduta tiene il suo ritardo in rosso.
 * - La `nota` della rata («fra 39 giorni», «lo studio la chiederà più avanti») sta sotto il titolo, una volta sola: la riga
 *   è la stessa al computer e, come card, al telefono.
 * - La colonna dell'azione, `[data-campo="azione"]`, l'ultima della riga: se `segnalabile`,
 *   `button[type="button"][data-azione="ho-fatto-il-bonifico"]` (nero, `portale.rate.segnala`; con una segnalazione non
 *   accolta dice `portale.rate.segnala_di_nuovo`, «Segnala di nuovo», ed è bianco, come nella bozza); altrimenti, se c'è un
 *   promemoria, `button[type="button"][data-azione="dettaglio"]` (`portale.rate.dettaglio`); altrimenti niente. Il clic
 *   emette `promemoria` con l'id del promemoria: la finestra la apre la pagina.
 *
 * Gli importi sono quelli del server: il componente non somma e non sottrae niente.
 *
 * Nella forma P4 (tappa 14, scelte D7 e D9): ogni piano è una riga chiusa (`[data-gestione][data-aperto]`, con il pulsante
 * `[data-azione="apri-piano"]` e `aria-expanded`) con il numero di rate e il totale; dalla decisione 1621 parte chiuso anche
 * il piano che ha una rata scaduta. Con `accorpata` o `sola` il titolo è «Tutte le rate». Il totale è una riga sola: importo, versato, resta
 * (`[data-totale]`); sotto, con `differenza`, la riga che spiega perché il versato dell'anno non è il versato sulle rate.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { router } from '@inertiajs/core';
import { posizioneDiProva } from '@/lib/portale/casiDiProva';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const RateDellUnita = (await import('./RateDellUnita.vue')).default;
const { classiDelBadge } = await import('@/lib/portale/casa');
const conLeClassi = (elemento: { classes: () => string[] }, classi: string) => classi.split(/\s+/).filter(Boolean).every((c) => elemento.classes().includes(c));

const GRIGLIA = '@4xl:grid-cols-[minmax(0,1.7fr)_136px_112px_112px_112px_138px_172px]';
const unitaDi = (palazzo: number, indice = 0) => posizioneDiProva(palazzo)!.unita[indice];
const monta = (palazzo: number, indice = 0) => mount(RateDellUnita, { props: { unita: unitaDi(palazzo, indice) } as never });
const testo = (w: { text: () => string }) => w.text().split(String.fromCharCode(160)).join(' ');

describe('RateDellUnita — la card e la tabella', () => {
    test('il titolo con il nome dell\'unità', () => {
        const w = monta(6);

        expect(w.find('[data-unita="61"]').exists()).toBe(true);
        expect(w.text()).toContain('portale.rate.titolo_unita');
        expect(w.text()).toContain('Scala B, interno 4');
    });

    test('le colonne sono fisse: la stessa griglia nell\'intestazione e in ogni riga', () => {
        const w = monta(6);
        const intestazione = w.findAll(`[class*="${GRIGLIA}"]`).filter((e) => e.attributes('data-rata') === undefined);

        expect(intestazione.length).toBeGreaterThan(0);
        for (const chiave of ['rata', 'scadenza', 'importo', 'versato', 'resta', 'stato']) {
            expect(intestazione[0].text()).toContain(`portale.rate.${chiave}`);
        }
        for (const riga of w.findAll('[data-rata]')) {
            expect(riga.classes(), riga.attributes('data-rata')).toContain(GRIGLIA);
        }
    });

    test('la tabella dipende dalla larghezza della card, non dello schermo: la radice è un contenitore, e nessuna riga usa md:grid-cols', () => {
        const w = monta(6);

        expect(w.find('[data-unita="61"]').classes()).toContain('@container');
        expect(w.html()).not.toMatch(/\bmd:grid-cols-\[/);
    });
});

describe('RateDellUnita — le rate per gestione', () => {
    test('due gestioni, nell\'ordine ricevuto, ognuna con le sue rate sotto', () => {
        const w = monta(6);
        const ordine = [...w.element.querySelectorAll('[data-gestione], [data-rata]')].map((e) => e.getAttribute('data-gestione') ?? e.getAttribute('data-rata'));

        expect(ordine).toEqual(['ordinaria-2026', 'o1-61', 'o2-61', 'o3-61', 'o4-61', 'tetto-2026', 't1-61', 't2-61']);
    });

    test('la riga della gestione: il nome, il numero di rate e il totale del server', () => {
        const riga = monta(6).find('[data-gestione="ordinaria-2026"]');

        expect(riga.text()).toContain('Gestione ordinaria 2026');
        expect(riga.text()).toContain('portale.rate.numero_rate#4');
        expect(testo(riga)).toContain('€ 1.248,00');
        expect(riga.text()).not.toContain('portale.rate.l_assemblea');
    });

    test('una gestione straordinaria dice quando è stata deliberata e porta all\'assemblea', () => {
        const riga = monta(6).find('[data-gestione="tetto-2026"]');

        expect(riga.text()).toContain('Lavori al tetto · straordinaria');
        expect(riga.text()).toContain('deliberata il 12/05');
        expect(riga.text()).toContain('portale.rate.numero_rate#2');
        expect(testo(riga)).toContain('€ 900,00');
        expect(riga.find('a[href="/user/assemblee/990805"]').text()).toContain('portale.rate.l_assemblea');
    });

    test('il totale della gestione è quello del server, non una somma delle righe', () => {
        const unita = unitaDi(6);
        unita.gestioni[0].totale = 777;
        const w = mount(RateDellUnita, { props: { unita } as never });

        expect(testo(w.find('[data-gestione="ordinaria-2026"]'))).toContain('€ 7,77');
    });

    test('in fondo i totali dell\'unità, quelli del server', () => {
        const totali = monta(6).find('[data-campo="totali"]');

        expect(totali.text()).toContain('portale.rate.totale');
        expect(testo(totali)).toContain('€ 2.148,00');
        expect(testo(totali)).toContain('€ 1.386,00');
        expect(testo(totali)).toContain('€ 312,00');

        const unita = unitaDi(6);
        unita.totali = { dovuto: 1, versato: 2, residuo: 3 };
        const altri = mount(RateDellUnita, { props: { unita } as never }).find('[data-campo="totali"]');
        expect(testo(altri)).toContain('€ 0,01');
        expect(testo(altri)).toContain('€ 0,03');
    });

    test('con una gestione sola: una riga di gestione, poi tutte le rate', () => {
        const w = monta(1);

        expect(w.findAll('[data-gestione]').map((g) => g.attributes('data-gestione'))).toEqual(['ordinaria-2026-2027']);
        expect(w.findAll('[data-rata]').map((r) => r.attributes('data-rata'))).toEqual(['0-11', '1-11', '2-11', '3-11', '4-11', '5-11']);
    });
});

describe('RateDellUnita — le righe, come oggi', () => {
    test('una rata da pagare ha il titolo, il giorno, il dovuto, il versato e quanto resta', () => {
        const riga = monta(6).find('[data-rata="o4-61"]');

        expect(riga.attributes('data-stato')).toBe('da_pagare');
        expect(riga.find('[data-campo="titolo"]').text()).toBe('Rata 4');
        expect(riga.find('[data-campo="scadenza"]').text()).toContain('31/12/2026');
        expect(testo(riga.find('[data-campo="dovuto"]'))).toContain('€ 312,00');
        expect(testo(riga.find('[data-campo="versato"]'))).toContain('€ 0,00');
        expect(testo(riga.find('[data-campo="residuo"]'))).toContain('€ 312,00');
        expect(riga.find('[data-stato-rata]').text()).toContain('portale.stati.da_pagare');
    });

    test('una rata non ancora richiesta: la sua dicitura e la nota, senza un «resta da pagare»', () => {
        const riga = monta(6).find('[data-rata="t2-61"]');

        expect(riga.attributes('data-stato')).toBe('non_emessa');
        expect(riga.find('[data-stato-rata]').text()).toContain('portale.stati.non_emessa');
        expect(riga.find('[data-campo="nota"]').text()).toBe('lo studio la chiederà più avanti');
        expect(riga.find('[data-campo="residuo"]').exists()).toBe(false);
    });

    test('la nota del server sotto il titolo, una volta sola, prima della scadenza: «fra 39 giorni»', () => {
        const riga = monta(6).find('[data-rata="o4-61"]');
        const html = riga.html();

        expect(riga.findAll('[data-campo="nota"]')).toHaveLength(1);
        expect(riga.find('[data-campo="nota"]').text()).toBe('fra 39 giorni');
        expect(html.indexOf('data-campo="titolo"')).toBeLessThan(html.indexOf('data-campo="nota"'));
        expect(html.indexOf('data-campo="nota"')).toBeLessThan(html.indexOf('data-campo="scadenza"'));
    });

    test('una riga senza nota non ha la riga della nota', () => {
        expect(monta(6).find('[data-rata="o1-61"] [data-campo="nota"]').exists()).toBe(false);
    });

    test('lo stato porta il suo tono; una rata scaduta dice da quanti giorni', () => {
        const w = monta(2);

        expect(w.find('[data-rata="1-21"] [data-stato-rata]').attributes('data-tono')).toBe('positivo');
        expect(w.find('[data-rata="0-21"] [data-stato-rata]').attributes('data-tono')).toBe('critico');
        expect(w.find('[data-rata="0-21"] [data-stato-rata]').text()).toContain('portale.stati.scaduta');
        expect(w.find('[data-rata="2-21"] [data-campo="ritardo"]').text()).toContain('portale.rate.ritardo#60');
        expect(w.find('[data-rata="2-21"] [data-campo="ritardo"]').attributes('data-tono')).toBe('critico');
        expect(w.find('[data-rata="0-21"] [data-campo="ritardo"]').exists()).toBe(false);
        expect(w.find('[data-rata="0-21"] [data-campo="nota"]').text()).toBe('Il debito della gestione 2025/2026');
    });

    test('un bonifico in verifica: un badge solo, «Bonifico in verifica», e sotto il titolo il giorno della segnalazione', () => {
        const riga = monta(2).find('[data-rata="2-21"]');
        const badge = riga.findAll('[data-stato-rata]');
        const sotto = riga.find('[data-segnalazione="in_verifica"]');

        expect(badge).toHaveLength(1);
        expect(badge[0].text()).toContain('portale.segnalazione.in_verifica');
        expect(badge[0].text()).not.toContain('portale.stati.');
        expect(badge[0].attributes('data-tono')).toBe('informazione');
        expect(conLeClassi(badge[0], classiDelBadge('informazione'))).toBe(true);
        expect(sotto.text()).toContain('portale.rate.segnalato_il');
        expect(sotto.text()).toContain('"giorno":"10/11"');
    });

    test('un bonifico da rivedere mostra un solo accesso alla segnalazione', () => {
        const riga = monta(2).find('[data-rata="3-21"]');
        const badge = riga.findAll('[data-stato-rata]');

        expect(badge).toHaveLength(1);
        expect(badge[0].text()).toContain('portale.segnalazione.rifiutata');
        expect(badge[0].attributes('data-tono')).toBe('avviso');
        expect(conLeClassi(badge[0], classiDelBadge('avviso'))).toBe(true);
        expect(riga.find('[data-azione="motivo"]').exists()).toBe(false);
        expect(riga.find('[data-azione="ho-fatto-il-bonifico"]').text()).toContain('portale.rate.correggi_segnalazione');
    });

    test('senza il giorno della segnalazione (un promemoria di prima), la riga usa il testo generico', () => {
        const unita = unitaDi(2);
        delete unita.rate.find((r) => r.id === '2-21')!.promemoria!.meta.reported_at;
        const w = mount(RateDellUnita, { props: { unita } as never });

        expect(w.find('[data-rata="2-21"] [data-segnalazione="in_verifica"]').text()).toContain('portale.rate.segnalato');
        expect(w.find('[data-rata="2-21"] [data-segnalazione="in_verifica"]').text()).not.toContain('segnalato_il');
    });

    test('senza una segnalazione la riga non ne parla', () => {
        const w = monta(2);

        expect(w.find('[data-rata="4-21"] [data-segnalazione]').exists()).toBe(false);
        expect(w.find('[data-rata="4-21"] [data-stato-rata]').text()).toContain('portale.stati.da_pagare');
        // «Da pagare» è ambra, come nella bozza (giro di correzioni 1).
        expect(w.find('[data-rata="4-21"] [data-stato-rata]').attributes('data-tono')).toBe('attenzione');
    });

    test('una riga a credito mostra il credito, non un importo da pagare', () => {
        const riga = monta(1).find('[data-rata="0-11"]');

        expect(testo(riga.find('[data-campo="credito"]'))).toContain('€ 60,00');
        expect(riga.find('[data-campo="residuo"]').exists()).toBe(false);
        expect(monta(1).find('[data-rata="4-11"] [data-campo="credito"]').exists()).toBe(false);
    });

    test('la parola «Credito» accanto all\'importo si vede a ogni larghezza: al computer sta nella colonna «Resta» (giro di correzioni 1)', () => {
        const riga = monta(1).find('[data-rata="0-11"]');
        const parola = riga.findAll('*').find((e) => e.text() === 'portale.rate.credito');

        expect(parola, 'la parola «Credito» nella riga').toBeTruthy();
        for (let e: Element | null = parola!.element; e && e !== riga.element; e = e.parentElement) {
            expect([...e.classList].filter((c) => /(^|:)hidden$/.test(c)), e.outerHTML.slice(0, 80)).toEqual([]);
        }
    });
});

describe('RateDellUnita — la colonna dell\'azione', () => {
    const cella = (w: ReturnType<typeof monta>, rata: string) => w.find(`[data-rata="${rata}"] [data-campo="azione"]`);

    test('una rata che si può segnalare: «Ho fatto il bonifico», nero, che non manda un modulo', () => {
        const w = monta(6);
        const pulsante = cella(w, 'o4-61').find('[data-azione="ho-fatto-il-bonifico"]');

        expect(pulsante.element.tagName).toBe('BUTTON');
        expect(pulsante.attributes('type')).toBe('button');
        expect(pulsante.text()).toContain('portale.rate.segnala');
        expect(pulsante.classes().some((c) => /^bg-(primary|slate-900|black|foreground)$/.test(c))).toBe(true);
        expect(cella(w, 'o4-61').find('[data-azione="dettaglio"]').exists()).toBe(false);
    });

    test('dove non si può segnalare ma c\'è un promemoria: «Vedi il dettaglio»', () => {
        const w = monta(2);

        for (const rata of ['1-21', '2-21', '5-21']) {
            const pulsante = cella(w, rata).find('[data-azione="dettaglio"]');
            expect(pulsante.element.tagName, rata).toBe('BUTTON');
            expect(pulsante.attributes('type'), rata).toBe('button');
            expect(pulsante.text(), rata).toContain('portale.rate.dettaglio');
            expect(cella(w, rata).find('[data-azione="ho-fatto-il-bonifico"]').exists(), rata).toBe(false);
        }
        expect(cella(w, '3-21').find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(true);
    });

    test('dopo una segnalazione non accolta il pulsante dice «Rivedi la segnalazione» ed è bianco', () => {
        const w = monta(2);
        const diNuovo = cella(w, '3-21').find('[data-azione="ho-fatto-il-bonifico"]');
        const primaVolta = cella(w, '4-21').find('[data-azione="ho-fatto-il-bonifico"]');

        expect(diNuovo.text()).toContain('portale.rate.correggi_segnalazione');
        expect(diNuovo.attributes('type')).toBe('button');
        expect(diNuovo.classes().some((c) => /^bg-(primary|slate-900|black|foreground)$/.test(c))).toBe(false);
        expect(primaVolta.text()).toContain('portale.rate.segnala');
        expect(primaVolta.text()).not.toContain('segnala_di_nuovo');
    });

    test('senza promemoria la cella è vuota', () => {
        const w = monta(5);

        expect(w.find('[data-rata="2-51"] [data-azione]').exists()).toBe(false);
    });

    test('lo decide il server, non lo stato né il promemoria', () => {
        const unita = unitaDi(2);
        unita.rate.find((r) => r.id === '1-21')!.segnalabile = true;
        unita.rate.find((r) => r.id === '4-21')!.segnalabile = false;
        const w = mount(RateDellUnita, { props: { unita } as never });

        expect(cella(w, '1-21').find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(true);
        expect(cella(w, '4-21').find('[data-azione="dettaglio"]').exists()).toBe(true);
    });

    test('la cella dell\'azione è l\'ultima della riga', () => {
        const riga = monta(6).find('[data-rata="o4-61"]');

        expect(riga.element.lastElementChild?.getAttribute('data-campo')).toBe('azione');
    });

    test('«Ho fatto il bonifico» chiede la finestra del bonifico con quella rata sola (`bonifico`); «Vedi il dettaglio» apre la finestra della rata (`promemoria`); niente altro', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => undefined as never);
        const post = vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
        const w = monta(6);

        await cella(w, 'o4-61').find('[data-azione="ho-fatto-il-bonifico"]').trigger('click');
        await cella(w, 'o1-61').find('[data-azione="dettaglio"]').trigger('click');

        expect(w.emitted('bonifico')).toEqual([[990604]]);
        expect(w.emitted('promemoria')).toEqual([[990601]]);
        expect(get).not.toHaveBeenCalled();
        expect(post).not.toHaveBeenCalled();
        get.mockRestore();
        post.mockRestore();
    });
});

describe('RateDellUnita — la rata pagata col credito (Coda 1147)', () => {
    const conLaCompensazione = (giorno: string | null) => {
        const unita = structuredClone(unitaDi(6));
        const rata = unita.rate.find((r) => r.id === '1-61') ?? unita.rate[0];
        rata.pagata_col_credito_il = giorno;

        return { unita, id: rata.id };
    };

    test('«Pagata col credito il 20/12/2026» sotto il titolo, in verde, per la rata che il server dice chiusa dal credito', () => {
        const { unita, id } = conLaCompensazione('2026-12-20');
        const w = mount(RateDellUnita, { props: { unita } as never });
        const riga = w.find(`[data-rata="${id}"]`);

        expect(riga.find('[data-campo="pagata-col-credito"]').text()).toBe('portale.rate.pagata_col_credito_il {"giorno":"20/12/2026"}');
        expect(riga.find('[data-campo="pagata-col-credito"]').classes()).toContain('text-emerald-700');
    });

    test('senza il campo (una rata pagata con un bonifico) la riga non lo dice', () => {
        const { unita, id } = conLaCompensazione(null);
        const w = mount(RateDellUnita, { props: { unita } as never });

        expect(w.find(`[data-rata="${id}"] [data-campo="pagata-col-credito"]`).exists()).toBe(false);
        expect(monta(6).find('[data-campo="pagata-col-credito"]').exists()).toBe(false);
    });
});

describe('RateDellUnita — l\'acconto su una rata non ancora emessa (8.3)', () => {
    test('8.3: un acconto su una rata non ancora emessa si vede nel versato, con la nota del server', () => {
        const unita = structuredClone(unitaDi(6));
        const rata = unita.rate.find((r) => r.id === 't2-61')!;
        rata.versato = 3595;
        rata.nota = 'versato su una rata non ancora emessa';
        const riga = mount(RateDellUnita, { props: { unita } as never }).find('[data-rata="t2-61"]');

        expect(testo(riga.find('[data-campo="versato"]'))).toContain('€ 35,95');
        expect(riga.find('[data-campo="versato"]').classes()).toContain('text-foreground');
        expect(riga.find('[data-campo="nota"]').text()).toBe('versato su una rata non ancora emessa');
        expect(riga.find('[data-campo="residuo"]').exists()).toBe(false);
    });

    test('8.3: senza acconto la rata non ancora emessa resta con il trattino', () => {
        expect(monta(6).find('[data-rata="t2-61"] [data-campo="versato"]').text()).toBe('—');
    });
});

describe('RateDellUnita — «Tutte le rate» nella forma P4 (tappa 14)', () => {
    const conProps = (palazzo: number, altre: Record<string, unknown> = {}) => mount(RateDellUnita, { props: { unita: unitaDi(palazzo), ...altre } as never });
    const visibile = (e: { attributes: (n: string) => string | undefined }) => !(e.attributes('style') ?? '').includes('display: none');

    test('i piani sono chiusi: per ognuno il nome, il numero di rate e il totale; le righe e le colonne non si vedono', () => {
        const w = conProps(6);
        const piani = w.findAll('[data-gestione]');

        expect(piani.map((p) => [p.attributes('data-gestione'), p.attributes('data-aperto')])).toEqual([['ordinaria-2026', 'no'], ['tetto-2026', 'no']]);
        expect(piani.map((p) => p.find('[data-azione="apri-piano"]').attributes('aria-expanded'))).toEqual(['false', 'false']);
        expect(visibile(w.find('#rate-61-ordinaria-2026'))).toBe(false);
        expect(visibile(w.find('[data-campo="colonne"]'))).toBe(false);
    });

    test('il pulsante apre e chiude il suo piano, e dice quale', async () => {
        const w = conProps(6);
        const pulsante = () => w.find('[data-gestione="tetto-2026"] [data-azione="apri-piano"]');

        expect(pulsante().attributes('aria-label')).toBe('portale.rate.apri_piano {"piano":"Lavori al tetto · straordinaria"}');
        expect(pulsante().attributes('aria-controls')).toBe('rate-61-tetto-2026');

        await pulsante().trigger('click');
        expect(pulsante().attributes('aria-expanded')).toBe('true');
        expect(pulsante().attributes('aria-label')).toBe('portale.rate.chiudi_piano {"piano":"Lavori al tetto · straordinaria"}');
        expect(visibile(w.find('#rate-61-tetto-2026'))).toBe(true);
        expect(visibile(w.find('#rate-61-ordinaria-2026'))).toBe(false);
        expect(visibile(w.find('[data-campo="colonne"]'))).toBe(true);

        await pulsante().trigger('click');
        expect(visibile(w.find('#rate-61-tetto-2026'))).toBe(false);
    });

    test('si apre anche toccando la riga del piano; il collegamento all\'assemblea non lo apre', async () => {
        const w = conProps(6);

        await w.find('[data-gestione="ordinaria-2026"]').trigger('click');
        expect(w.find('[data-gestione="ordinaria-2026"]').attributes('data-aperto')).toBe('si');

        await w.find('[data-gestione="tetto-2026"] a').trigger('click');
        expect(w.find('[data-gestione="tetto-2026"]').attributes('data-aperto')).toBe('no');
    });

    test('anche il piano con una rata scaduta parte chiuso (decisione 1621): le scadute sono già in «Da pagare adesso»', () => {
        const w = conProps(2);

        expect(w.find('[data-gestione="ordinaria-2026-2027"]').attributes('data-aperto')).toBe('no');
        expect(visibile(w.find('#rate-21-ordinaria-2026-2027'))).toBe(false);
    });

    test('il titolo è «Tutte le rate» con una scheda sola o accorpata; altrimenti il nome dell\'unità', () => {
        expect(conProps(6, { sola: true }).find('h3').text()).toBe('portale.rate.tutte_titolo');
        expect(conProps(6, { accorpata: true }).find('h3').text()).toBe('portale.rate.tutte_titolo');
        expect(conProps(6, { sola: true }).text()).toContain('portale.rate.tutte_descrizione');
        expect(conProps(6).find('h3').text()).toContain('portale.rate.titolo_unita');
    });

    test('la riga del totale: importo, versato e resta, del server, su una riga', () => {
        const totali = conProps(6).find('[data-campo="totali"]');

        expect(testo(totali.find('[data-totale="dovuto"]'))).toBe('€ 2.148,00');
        expect(testo(totali.find('[data-totale="versato"]'))).toBe('€ 1.386,00');
        expect(testo(totali.find('[data-totale="residuo"]'))).toBe('€ 312,00');
        for (const chiave of ['totale_importo', 'totale_versato', 'totale_resta']) {
            expect(totali.text()).toContain(`portale.rate.${chiave}`);
        }
    });

    test('D9: sotto il totale la differenza su una rata non ancora emessa, con la cifra e l\'anno del server', () => {
        const w = conProps(6, { differenza: { differenza: 1080, verso: 'anno', rate_non_emesse: 1 }, anno: '2026' });

        expect(testo(w.find('[data-campo="differenza"]'))).toBe('portale.rate.differenza_non_emesse#1 {"importo":"€ 10,80","anno":"2026"}');
    });

    test('D9: le altre due frasi, e niente quando la differenza non c\'è', () => {
        expect(testo(conProps(6, { differenza: { differenza: 500, verso: 'anno', rate_non_emesse: 0 }, anno: '2026' }).find('[data-campo="differenza"]')))
            .toBe('portale.rate.differenza_anno {"importo":"€ 5,00","anno":"2026"}');
        expect(testo(conProps(6, { differenza: { differenza: 500, verso: 'rate', rate_non_emesse: 0 }, anno: '2026' }).find('[data-campo="differenza"]')))
            .toBe('portale.rate.differenza_rate {"importo":"€ 5,00","anno":"2026"}');
        expect(conProps(6, { differenza: null }).find('[data-campo="differenza"]').exists()).toBe(false);
        expect(conProps(6).find('[data-campo="differenza"]').exists()).toBe(false);
    });

    test('niente viola, indaco o porpora (decisione 1515)', () => {
        for (const palazzo of [1, 2, 5, 6, 7]) {
            expect(conProps(palazzo).html(), `palazzo ${palazzo}`).not.toMatch(/\b(?:[a-z0-9]+:)*(?:bg|text|border|ring)-(?:violet|indigo|purple|fuchsia)-\d/);
        }
    });
});
