// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * beta.44 — Il pannello dei saldi decide sul lucchetto CALCOLATO, non sul flag grezzo.
 *
 * Il difetto che questo file chiude era invisibile alla suite per costruzione. La beta.33
 * aveva spostato la soglia del blocco da «esiste un piano» a «il piano è emesso o incassato»
 * e l'aveva coperta con venticinque test — **tutti lato server**. Il pannello continuava a
 * guardare `is_applicato`, che `SaldoEsercizioService` accende alla *generazione* del piano:
 * fra generazione ed emissione il server accettava la correzione e l'interfaccia mostrava il
 * lucchetto. Nessun test JS toccava questo componente, quindi la divergenza fra le due metà
 * non aveva modo di accendere niente.
 *
 * È il motivo per cui il test monta il componente invece di provare una funzione: il difetto
 * vive in un `v-if` del template, e si vede solo arrivando fino ai pulsanti che l'utente
 * trova — o non trova — accanto alla riga.
 *
 * L'altra metà del contratto — che il server calcoli davvero `e_bloccato` da
 * `PianoRate::eImmutabile()` e non dal flag grezzo — è fissata da
 * `tests/Feature/Gestionale/SaldiLucchettoInterfacciaTest.php`. I due lati vanno letti
 * insieme, come nella beta.35.
 */

import { describe, expect, test, vi } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { mount } from '@vue/test-utils';

// `router` viene toccato solo dagli handler (modifica, eliminazione, sblocco): al montaggio
// non serve, ma il modulo va comunque risolto.
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { post: vi.fn(), put: vi.fn(), delete: vi.fn(), reload: vi.fn() },
}));

const SaldiDetailPanel = (await import('./SaldiDetailPanel.vue')).default;

const GESTIONE = { id: 7, nome: 'Ordinaria 2026', tipo: 'ordinaria', saldo_applicato: true };

/**
 * Un saldo come arriva dal payload. `is_applicato` è **sempre acceso**: è lo stato che il
 * servizio lascia quando un piano assorbe i pregressi, e il senso di questi test è che non
 * sia più lui a decidere.
 */
function saldo(overrides: Record<string, unknown> = {}) {
    return {
        id: 1,
        saldo_iniziale: 50000,
        is_applicato: true,
        e_bloccato: false,
        origine: 'manuale',
        gestione_id: GESTIONE.id,
        anagrafica_id: 11,
        piano_rate_id: 3,
        piano_rate: { id: 3, nome: 'Piano 2026' },
        gestione: GESTIONE,
        anagrafica: { id: 11, nome: 'Rossi', cognome: '' },
        ...overrides,
    };
}

function montaPannello(saldi: ReturnType<typeof saldo>[]) {
    return mount(SaldiDetailPanel, {
        props: {
            immobile: { id: 1, nome: 'Int 1', interno: '1', anagrafiche: [], saldi },
            gestioni: [GESTIONE],
            esercizio: { id: 41, nome: '2026' },
            condominio: { id: 28, nome: 'Condominio Test' },
            valoriInCentesimi: true,
        },
    });
}

/** I pulsanti di modifica ed eliminazione compaiono solo su un saldo davvero libero. */
function haPulsantiDiModifica(wrapper: ReturnType<typeof montaPannello>): boolean {
    return wrapper.findAll('button').some(b => b.attributes('class')?.includes('hover:text-indigo-500'));
}

function haLucchetto(wrapper: ReturnType<typeof montaPannello>): boolean {
    return wrapper.findAll('button').some(b => b.attributes('title') === 'Saldo Bloccato');
}

/**
 * Le gestioni nascono chiuse: l'avviso vive nel corpo del gruppo e si vede aprendolo, che è
 * il momento in cui l'amministratore sta guardando quei saldi.
 */
async function apriPrimaGestione(wrapper: ReturnType<typeof montaPannello>): Promise<void> {
    await wrapper.findAll('button').find(b => b.text().includes('Ordinaria 2026'))!.trigger('click');
    await wrapper.vm.$nextTick();
}

describe('il lucchetto segue e_bloccato, non is_applicato', () => {
    test('un saldo di un piano generato ma non emesso resta modificabile', async () => {
        // Il caso della voce: `is_applicato` acceso, ma il piano non è emesso. Prima qui
        // compariva il lucchetto e l'unica via d'uscita era cancellare il piano.
        const wrapper = montaPannello([saldo({ e_bloccato: false })]);
        await wrapper.vm.$nextTick();

        expect(haLucchetto(wrapper)).toBe(false);
        expect(haPulsantiDiModifica(wrapper)).toBe(true);
    });

    test('un saldo di un piano emesso mostra il lucchetto', async () => {
        const wrapper = montaPannello([saldo({ e_bloccato: true })]);
        await wrapper.vm.$nextTick();

        expect(haLucchetto(wrapper)).toBe(true);
        expect(haPulsantiDiModifica(wrapper)).toBe(false);
    });

    test('il flag grezzo da solo non blocca più niente', async () => {
        // La regressione che questo file esiste per impedire: se qualcuno tornasse a
        // leggere `is_applicato`, questo test si accenderebbe. I due saldi hanno lo stesso
        // flag grezzo e destini opposti.
        const wrapper = montaPannello([
            saldo({ id: 1, e_bloccato: false }),
            saldo({ id: 2, e_bloccato: true, saldo_iniziale: 30000 }),
        ]);
        await wrapper.vm.$nextTick();

        expect(wrapper.findAll('button').filter(b => b.attributes('title') === 'Saldo Bloccato')).toHaveLength(1);
    });
});

describe('l\'avviso sul ricalcolo', () => {
    test('compare quando un piano non emesso ha già assorbito i saldi', async () => {
        // Rendere di nuovo raggiungibili quei saldi senza dirlo sarebbe un regalo avvelenato:
        // le quote già generate restano quelle vecchie finché non si preme «Ricalcola».
        const wrapper = montaPannello([saldo({ e_bloccato: false, piano_rate_id: 3 })]);
        await apriPrimaGestione(wrapper);

        expect(wrapper.text()).toContain('Ricalcola');
    });

    test('non compare su un saldo che nessun piano ha toccato', async () => {
        // Un avviso che compare sempre è un avviso che si impara a non leggere.
        const wrapper = montaPannello([
            saldo({ e_bloccato: false, is_applicato: false, piano_rate_id: null, piano_rate: null }),
        ]);
        await apriPrimaGestione(wrapper);

        expect(wrapper.text()).not.toContain('Ricalcola');
    });
});

/**
 * 1.11.0-beta.42, rilievi V9, T6 e T8: la modale del lucchetto dice la ragione vera per cui il piano è fermo, il suo rimedio, e
 * propone di annullare le emissioni solo se il piano ne ha e nessun passaggio lo tiene fermo. Il lato server (`fermo_del_piano`
 * con perché, rimedi e ragioni) è in `StatoDelPianoDopoPassaggioTest` («V9»); qui la metà che l'utente legge.
 */
describe('la modale del lucchetto e la ragione del fermo', () => {
    async function apriModale(fermo: Record<string, unknown> | null) {
        const wrapper = montaPannello([saldo({ e_bloccato: true, fermo_del_piano: fermo })]);
        await wrapper.vm.$nextTick();
        await wrapper.findAll('button').find(b => b.attributes('title') === 'Saldo Bloccato')!.trigger('click');
        await wrapper.vm.$nextTick();

        return document.body.textContent + wrapper.text();
    }

    test('un piano fermo solo per il conguaglio di un passaggio: il perché e il rimedio del server, nessuna «Opzione A»', async () => {
        const testo = await apriModale({
            perche: 'è stato preso nel conguaglio del passaggio Ugo Venditore → Elsa Acquirente, Interno 1, dal 1 maggio 2026',
            rimedi: ['annulla quel passaggio dallo storico della sua unità («Passaggi registrati», dall\'ultimo) e registralo di nuovo'],
            ragioni: ['conguaglio'],
        });

        expect(testo).toContain('è stato preso nel conguaglio del passaggio Ugo Venditore → Elsa Acquirente, Interno 1, dal 1 maggio 2026');
        expect(testo).toContain('Per correggere il saldo: annulla quel passaggio dallo storico della sua unità');
        expect(testo).not.toContain('Opzione A');
        expect(testo).not.toContain('risulta già emesso in contabilità');
    });

    test('un piano con emissioni e un conguaglio: niente «Opzione A», perché annullate le emissioni il passaggio lo tiene fermo lo stesso', async () => {
        const testo = await apriModale({ perche: 'ha già quote a giornale ed è stato preso nel conguaglio del passaggio …', rimedi: ['annulla le emissioni dalla pagina del piano, se non hanno incassi'], ragioni: ['scrittura', 'conguaglio'] });

        expect(testo).not.toContain('Opzione A');
    });

    test('un piano con emissioni e un incasso: niente «Opzione A», perché annullate le emissioni l\'incasso lo tiene fermo (e un\'emissione con incassi non si annulla)', async () => {
        const testo = await apriModale({ perche: 'ha già quote a giornale e ha un incasso su una sua quota', rimedi: ['annulla quel movimento (lo registri di nuovo dopo)', 'annulla le emissioni dalla pagina del piano, se non hanno incassi'], ragioni: ['scrittura', 'incasso'] });

        expect(testo).not.toContain('Opzione A');
    });

    test('un piano con le sole emissioni: l\'«Opzione A» c\'è', async () => {
        const testo = await apriModale({ perche: 'ha già quote a giornale', rimedi: ['annulla le emissioni dalla pagina del piano, se non hanno incassi'], ragioni: ['scrittura'] });

        expect(testo).toContain('Opzione A');
        expect(testo).toContain('ha già quote a giornale');
    });

    test('senza `fermo_del_piano` (dati di prima) il testo di prima, con l\'«Opzione A»', async () => {
        const testo = await apriModale(null);

        expect(testo).toContain('risulta già emesso in contabilità o con incassi registrati');
        expect(testo).toContain('Opzione A');
    });
});

describe('il saldo dell\'intero immobile (Coda 902)', () => {
    // La regola del motore: i titolari del primo giorno dell'esercizio del saldo (`GenerateSaldiAction::giornoDellaRegola`), non di quando si genera.
    test('la scelta dice a chi va con il giorno della regola, non «al momento della generazione»', () => {
        const sorgente = readFileSync(resolve(process.cwd(), 'resources/js/components/gestionale/saldi/SaldiDetailPanel.vue'), 'utf8');

        expect(sorgente).toContain('Solidale. Il piano rate lo divide fra chi aveva un diritto reale sull\'unità il primo giorno dell\'esercizio del saldo, mai l\'inquilino; prima di generarlo vedi chi pagherà (Art. 63).');
        expect(sorgente).not.toContain('al momento della generazione');
    });
});


describe('il segno prima dell\'euro, come nelle altre pagine (Coda 1270)', () => {
    test.each([
        ['un debito', 9000, '+ € 90,00'],
        ['un credito', -9000, '− € 90,00'],
    ])('%s: il saldo netto in testa e quello della gestione', async (_caso, saldo_iniziale, scritto) => {
        const testo = montaPannello([saldo({ saldo_iniziale })]).text().replace(/\s+/g, ' ');
        expect(testo.split(scritto as string).length - 1).toBe(2);
        expect(testo).not.toMatch(/€ ?[+−-]/);
    });

    test('debiti e crediti pari: zero, senza segno', async () => {
        const testo = montaPannello([saldo(), saldo({ id: 2, saldo_iniziale: -50000 })]).text().replace(/\s+/g, ' ');
        expect(testo).toContain('€ 0,00');
        expect(testo).not.toMatch(/[+−-] ?€ 0,00/);
    });
});

describe('il saldo portato dall\'anno prima, al telefono', () => {
    test('crediti e debiti uno sotto l\'altro fino a 640 px, e «1 voce» al singolare', async () => {
        const wrapper = montaPannello([saldo({ e_riporto: true, e_bloccato: true, riporto_anno: '2025', descrizione: 'Dal 2025: conguaglio € 200,00, rate non pagate € 125,00' })]);
        await wrapper.findAll('button').find((b) => b.text().includes('Ordinaria 2026'))!.trigger('click');

        // Due colonne in 390 px tagliavano il nome della persona alle prime due lettere.
        expect(wrapper.get('[data-testid="crediti-e-debiti"]').classes()).toEqual(expect.arrayContaining(['grid-cols-1', 'sm:grid-cols-2']));
        expect(wrapper.get('[data-testid="badge-riporto"]').text()).toBe('dal 2025');
        expect(wrapper.text()).toContain('1 voce');
        expect(wrapper.text()).not.toContain('1 voci');
    });
});

describe('la scritta del saldo riportato porta al conguaglio dell\'anno prima (Coda 1115)', () => {
    const SCRITTA = 'Dal 2025: conguaglio € 200,00, rate non pagate € 125,00';
    const apri = async (extra: Record<string, unknown>) => {
        const wrapper = montaPannello([saldo({ e_riporto: true, e_bloccato: true, riporto_anno: '2025', descrizione: SCRITTA, ...extra })]);
        await wrapper.findAll('button').find((b) => b.text().includes('Ordinaria 2026'))!.trigger('click');
        return wrapper;
    };

    test('con l\'indirizzo del server la scritta è il collegamento, sottolineato a puntini, con la freccia', async () => {
        const wrapper = await apri({ riporto_href: '/admin/gestionale/3/esercizi/25/rendiconto/conguaglio?solo=p12' });
        const link = wrapper.get('[data-testid="nota-del-saldo"] [data-testid="scritta-del-riporto"]');

        expect(link.element.tagName).toBe('A');
        expect(link.attributes('href')).toBe('/admin/gestionale/3/esercizi/25/rendiconto/conguaglio?solo=p12');
        expect(link.text()).toBe(SCRITTA);
        expect(link.classes()).toEqual(expect.arrayContaining(['underline', 'decoration-dotted', 'hover:decoration-solid']));
        expect(link.find('svg').exists()).toBe(true);
    });

    test('senza indirizzo (un saldo senza persona) resta testo', async () => {
        const wrapper = await apri({ riporto_href: null });

        expect(wrapper.get('[data-testid="nota-del-saldo"]').text()).toBe(SCRITTA);
        expect(wrapper.find('[data-testid="scritta-del-riporto"]').exists()).toBe(false);
    });
});
