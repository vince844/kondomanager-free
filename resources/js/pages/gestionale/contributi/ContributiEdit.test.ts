// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 438 (decisione 183.1): la pagina del già versato chiede per quale esercizio vale («Vale per»), una scelta per voce come la natura.
 *
 * - aperta e salvata senza toccare niente manda ciò che ha ricevuto, anche l'esercizio, con dati scomodi (due righe sulla stessa unità, una senza persona,
 *   un importo di un centesimo, la liquidità già dichiarata su una cassa);
 * - senza una scelta (una voce nuova, o righe di esercizi diversi) non salva e lo dice; con righe di esercizi diversi dice quali sono;
 * - «Tutti gli esercizi» si manda come `tutti`.
 *
 * Le props sono quelle che manda `ContributoVersatoController::edit` (i test Pest di `Beta1_112GiaVersatoTest` provano il server). La pagina è quella vera:
 * si stubbano la cornice, la guida, la modale della liquidità e il campo degli importi.
 *
 * «Vale per» e «Versato da» sono `v-select`, come i menu del resto del programma: si scelgono come li sceglie la persona.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import vSelect from 'vue-select';
import type { CassaDellaVoce } from '@/lib/gestionale/contributi/giaVersatoInCassa';

// `put` chiude come Inertia: il pulsante torna attivo (`onFinish`).
const router = vi.hoisted(() => ({ put: vi.fn((_u: string, _d: unknown, o?: { onFinish?: () => void }) => o?.onFinish?.()), get: vi.fn(), post: vi.fn() }));
const toast = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    router,
    usePage: () => ({ props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
vi.mock('@/components/ui/toast', () => ({ useToast: () => ({ toast }) }));

const ContributiEdit = (await import('@/pages/gestionale/contributi/ContributiEdit.vue')).default;

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    StrutturaLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: true,
    GiaVersatoGuide: true,
    ModalLiquiditaGiaVersato: true,
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
    // La finestra di «Vale per» con righe non salvate: aperta, i suoi due pulsanti.
    AlertDialog: { props: ['open'], template: '<div v-if="open" data-testid="finestra"><slot /></div>' },
    AlertDialogContent: { template: '<div><slot /></div>' }, AlertDialogHeader: { template: '<div><slot /></div>' }, AlertDialogFooter: { template: '<div><slot /></div>' },
    AlertDialogTitle: { template: '<div><slot /></div>' }, AlertDialogDescription: { template: '<div><slot /></div>' },
    AlertDialogCancel: { template: '<button type="button"><slot /></button>' },
    AlertDialogAction: { template: '<button type="button"><slot /></button>' },
};

const ESERCIZI = [{ id: 26, nome: 'Esercizio 2026', stato: 'aperto' }, { id: 27, nome: 'Esercizio 2027', stato: 'aperto' }];
const riga = (chiave: string, immobile: number, persona: number | null, versato: number) => ({
    chiave, immobile_id: immobile, anagrafica_id: persona, nome: `Interno ${immobile}`, interno: String(immobile), millesimi: 500, quota_lorda: 60000, quota_lorda_unita: 60000, gia_versato: versato,
});
const RIGHE = [riga('1:7', 1, 7, 12345), riga('1:0', 1, null, 678), riga('2:8', 2, 8, 1)];

let pagina: VueWrapper | null = null;

function monta(o: { vale_per?: 'tutti' | number | null; vale_per_diversi?: string[]; esercizi?: typeof ESERCIZI; righe?: typeof RIGHE; titolari?: Record<number, unknown[]>; esercizio_di_calcolo?: number | null; importo?: number; senza_titolare?: Record<number, Record<number, number>>; titolari_nel_tempo?: Record<number, unknown[]>; in_cassa?: CassaDellaVoce[]; casse?: unknown[]; liquidita_stato?: 'registrata_in_cassa' | null } = {}) {
    pagina = mount(ContributiEdit, {
        attachTo: document.body,
        props: {
            condominio: { id: 3, nome: 'Condominio Demo' } as never,
            voce: { id: 11, nome: 'Spese generali', importo_cents: o.importo ?? 120000, gestione: 'Gestione ordinaria' },
            righe: o.righe ?? RIGHE,
            titolari: (o.titolari ?? { 1: [{ id: 7, nome: 'Ugo', tipologia: 'proprietario', quota: 100 }], 2: [{ id: 8, nome: 'Bice', tipologia: 'proprietario', quota: 100 }] }) as never,
            natura: 'avanzo', descrizione: 'Delibera del 12/05/2025', stima_semplificata: false, ripartizione_mista: false,
            liquidita_stato: o.liquidita_stato === undefined ? 'registrata_in_cassa' : o.liquidita_stato, cassa_id: o.liquidita_stato === null ? null : 9,
            casse: (o.casse ?? []) as never, in_cassa: o.in_cassa ?? [],
            esercizi: o.esercizi ?? ESERCIZI,
            vale_per: o.vale_per === undefined ? 27 : o.vale_per,
            vale_per_diversi: o.vale_per_diversi ?? [],
            esercizio_di_calcolo: o.esercizio_di_calcolo ?? null,
            senza_titolare: o.senza_titolare ?? {},
            titolari_nel_tempo: (o.titolari_nel_tempo ?? {}) as never,
        },
        global: { stubs },
    });

    return pagina;
}

type Voce = { valore: number | string; etichetta: string };
const menu = () => pagina!.findAllComponents(vSelect);
const menuValePer = () => menu().find((m) => m.props('inputId') === 'vale-per')!;
const menuDiRiga = (i = 0) => menu().filter((m) => m.props('inputId') !== 'vale-per')[i];
const vociDi = (m: ReturnType<typeof menuValePer>) => m.props('options') as Voce[];
/** Sceglie dal menu la voce con quel valore, come un clic. */
async function scegli(m: ReturnType<typeof menuValePer>, valore: number | string) {
    (m.vm as unknown as { select: (o: unknown) => void }).select(vociDi(m).find((o) => o.valore === valore));
    await flushPromises();
}
const scelto = (m: ReturnType<typeof menuValePer>) => m.find('.vs__selected').exists() ? m.get('.vs__selected').text().replace(/\s+/g, ' ') : null;

async function salva() {
    const bottone = pagina!.findAll('button').find(b => b.text().includes('Salva'));
    await bottone!.trigger('click');
    await flushPromises();
}

afterEach(() => {
    pagina?.unmount();
    pagina = null;
    router.put.mockClear();
    router.get.mockClear();
    toast.mockReset();
});

describe('Coda 438 — «Vale per» nella pagina del già versato', () => {
    test('aperta e salvata senza toccare niente: il corpo è uguale ai dati ricevuti, esercizio compreso', async () => {
        monta();
        await salva();

        expect(router.put).toHaveBeenCalledTimes(1);
        expect(router.put.mock.calls[0][1]).toEqual({
            natura: 'avanzo',
            vale_per: 27,
            descrizione: 'Delibera del 12/05/2025',
            righe: [
                { immobile_id: 1, anagrafica_id: 7, gia_versato: 12345, data_versamento: null, a_chi: null, nota: null },
                { immobile_id: 1, anagrafica_id: null, gia_versato: 678, data_versamento: null, a_chi: null, nota: null },
                { immobile_id: 2, anagrafica_id: 8, gia_versato: 1, data_versamento: null, a_chi: null, nota: null },
            ],
            liquidita_stato: 'registrata_in_cassa',
            cassa_id: 9,
            nota_acconto: null,
        });
    });

    test('le scelte sono gli esercizi ricevuti, in quell\'ordine, e «Tutti gli esercizi»; «Tutti gli esercizi» si manda come «tutti»', async () => {
        monta({ vale_per: 'tutti' });
        expect(vociDi(menuValePer()).map(o => o.etichetta)).toEqual(['Esercizio 2026', 'Esercizio 2027', 'Tutti gli esercizi']);
        expect(scelto(menuValePer())).toBe('Tutti gli esercizi');
        expect(document.body.textContent).toContain('La gestione di questa voce è in più esercizi');

        await scegli(menuValePer(), 26);
        await salva();
        expect(router.put.mock.calls[0][1].vale_per).toBe(26);

        await scegli(menuValePer(), 'tutti');
        await salva();
        expect(router.put.mock.calls[1][1].vale_per).toBe('tutti');
    });

    test('senza una scelta non salva, e dice che cosa manca', async () => {
        monta({ vale_per: null });
        expect(scelto(menuValePer())).toBeNull();
        expect(menuValePer().get('input').attributes('placeholder')).toBe('Scegli l\'esercizio…');
        await salva();

        expect(router.put).not.toHaveBeenCalled();
        expect(toast).toHaveBeenCalledWith(expect.objectContaining({ description: 'Scegli per quale esercizio vale il già versato.' }));
    });

    test('le righe di esercizi diversi (decisione 1115): la pagina nomina gli altri esercizi, e dice che salvando si sostituiscono solo quelle mostrate', async () => {
        monta({ vale_per: 26, vale_per_diversi: ['Esercizio 2027', 'Tutti gli esercizi'] });

        expect(document.body.textContent).toContain('Questa voce ha già versato anche in: Esercizio 2027, Tutti gli esercizi. Qui ci sono le righe dell\'esercizio scelto in «Vale per»: salvando si sostituiscono solo quelle.');
    });

    test('il riquadro dell\'effetto dice per quali piani vale il già versato: quelli dell\'esercizio scelto, o tutti i piani della voce', async () => {
        monta({ vale_per: 26 });
        expect(document.body.textContent).toContain('Effetto sui piani rate di «Esercizio 2026»');
        expect(document.body.textContent).not.toContain('Effetto sul prossimo piano rate');

        await scegli(menuValePer(), 'tutti');
        expect(document.body.textContent).toContain('Effetto sui piani rate della voce, in tutti gli esercizi');
    });

    test('con una gestione di un esercizio solo e «Tutti gli esercizi» il riquadro dice il prossimo piano rate', async () => {
        monta({ vale_per: 'tutti', esercizi: [ESERCIZI[0]] });

        expect(document.body.textContent).toContain('Effetto sul prossimo piano rate');
        expect(document.body.textContent).not.toContain('in tutti gli esercizi');
    });
});

describe('«Versato da» offre anche chi ha venduto', () => {
    // Come le manda `ContributoVersatoController::edit`: prima il titolare di oggi, poi chi lo è stato, con i suoi periodi.
    const TITOLARI = {
        1: [
            { id: 7, nome: 'Elsa', tipologia: 'proprietario', quota: 100, chiusa_il: null, periodi: [], in_corso: true },
            { id: 9, nome: 'Ugo', tipologia: 'proprietario', quota: 100, chiusa_il: '2024-07-01', periodi: [{ dal: '2019-01-01', al: '2024-07-01' }], in_corso: false },
            { id: 10, nome: 'Rita', tipologia: 'usufruttuario', quota: 50, chiusa_il: '2018-12-31',
                periodi: [{ dal: null, al: '2009-12-31' }, { dal: '2012-03-05', al: '2018-12-31' }], in_corso: false },
        ],
    };
    const scelte = () => vociDi(menuDiRiga()).map(o => o.etichetta.replace(/\s+/g, ' '));

    test('accanto a chi non è più titolare c\'è il suo periodo, anche se sono due', () => {
        monta({ righe: [riga('1:7', 1, 7, 0)], titolari: TITOLARI });

        expect(scelte()).toEqual([
            'L\'unità (senza persona)',
            'Elsa · proprietario 100 %',
            'Ugo · proprietario 100 % · dal 01/01/2019 al 01/07/2024',
            'Rita · usufruttuario 50 % · fino al 31/12/2009 e dal 05/03/2012 al 31/12/2018',
        ]);
    });

    test('con la riga del titolare di oggi già presente, «+ persona» aggiunge chi ha venduto, e il salvataggio lo manda', async () => {
        monta({ righe: [riga('1:7', 1, 7, 12000)], titolari: TITOLARI });
        const piu = pagina!.findAll('button').find(b => b.text() === '+ persona');
        expect(piu).toBeDefined();

        await piu!.trigger('click');
        await flushPromises();
        await salva();

        expect(router.put.mock.calls[0][1].righe).toEqual([
            { immobile_id: 1, anagrafica_id: 7, gia_versato: 12000, data_versamento: null, a_chi: null, nota: null },
            { immobile_id: 1, anagrafica_id: 9, gia_versato: 0, data_versamento: null, a_chi: null, nota: null },
        ]);
    });

    test('scelto dal menu, chi ha venduto va al salvataggio con la sua cifra', async () => {
        monta({ righe: [riga('1:7', 1, 7, 50000)], titolari: TITOLARI });

        await scegli(menuDiRiga(), 9);
        await salva();

        expect(router.put.mock.calls[0][1].righe).toEqual([{ immobile_id: 1, anagrafica_id: 9, gia_versato: 50000, data_versamento: null, a_chi: null, nota: null }]);
    });

    test('«L\'unità (senza persona)», con la maiuscola, si sceglie e va senza persona', async () => {
        monta({ righe: [riga('1:7', 1, 7, 500)], titolari: TITOLARI });
        expect(scelto(menuDiRiga())).toBe('Elsa · proprietario 100 %');

        await scegli(menuDiRiga(), 0);
        expect(scelto(menuDiRiga())).toBe('L\'unità (senza persona)');
        expect(menuDiRiga().element.parentElement!.classList.contains('w-72')).toBe(true);
        await salva();

        expect(router.put.mock.calls[0][1].righe).toEqual([{ immobile_id: 1, anagrafica_id: null, gia_versato: 500, data_versamento: null, a_chi: null, nota: null }]);
    });

    test('una persona che ha già la sua riga sull\'unità si rifiuta, e il menu resta sulla scelta di prima', async () => {
        monta({ righe: [riga('1:7', 1, 7, 100), riga('1:9', 1, 9, 200)], titolari: TITOLARI });

        await scegli(menuDiRiga(1), 7);

        expect(toast).toHaveBeenCalledWith(expect.objectContaining({ title: 'Persona già presente' }));
        expect(scelto(menuDiRiga(1))).toBe('Ugo · proprietario 100 % · dal 01/01/2019 al 01/07/2024');
    });

    test('una persona salvata che non è fra le scelte lascia il menu vuoto, senza scrivere il suo numero', () => {
        monta({ righe: [riga('1:99', 1, 99, 100)], titolari: TITOLARI });

        expect(scelto(menuDiRiga())).toBeNull();
    });

    test('il menu della tabella si apre fuori dalla tabella, che scorre di lato: non lo taglia', () => {
        monta({ righe: [riga('1:7', 1, 7, 0)], titolari: TITOLARI });

        expect(menuDiRiga().props('appendToBody')).toBe(true);
        expect(menuValePer().props('appendToBody')).toBe(false);
        expect(pagina!.find('select').exists()).toBe(false);
    });
});

describe('L\'anteprima conta i giorni e la spesa dell\'unità una volta sola, come il piano', () => {
    // «Pulizie» € 700,00 sull'Interno 1; il 2024 di 366 giorni: Ugo fino al 01/07 (183), Elsa dal 02/07 (183). Le parti come le manda il server.
    const ES = [{ id: 24, nome: 'Esercizio 2024', stato: 'aperto' }];
    const TITOLARI = {
        1: [
            { id: 7, nome: 'Elsa', tipologia: 'proprietario', quota: 100, chiusa_il: null, periodi: [], in_corso: true, parti: { 24: 0.5 } },
            { id: 9, nome: 'Ugo', tipologia: 'proprietario', quota: 100, chiusa_il: '2024-07-01', periodi: [{ dal: '2019-01-01', al: '2024-07-01' }], in_corso: false, parti: { 24: 0.5 } },
        ],
    };
    const r700 = (chiave: string, persona: number | null, versato: number, lorda = 70000) => ({ ...riga(chiave, 1, persona, versato), quota_lorda: lorda, quota_lorda_unita: 70000 });
    const opzioni = { esercizi: ES, vale_per: 'tutti' as const, esercizio_di_calcolo: 24, titolari: TITOLARI, importo: 70000 };
    const celle = () => pagina!.findAll('tbody tr').map(tr => tr.findAll('td').map(td => td.text().replace(/\s+/g, ' ').trim()));
    const piede = () => pagina!.find('tfoot tr').findAll('td').map(td => td.text().replace(/\s+/g, ' ').trim());

    test('con la sola riga di Ugo a € 500,00: la sua quota è € 350,00, € 150,00 in eccesso, e si chiedono € 350,00 agli altri titolari', () => {
        monta({ ...opzioni, righe: [r700('1:9', 9, 50000, 70000)] });

        const [ugo, resto] = celle();
        expect(ugo[4]).toContain('350,00');
        expect(ugo[6]).toContain('0,00');
        expect(ugo[6]).toContain('150,00 in eccesso');
        expect(resto[1]).toBe('Gli altri titolari dell\'unità, per la loro parte');
        expect(resto[2]).toContain('350,00');
        expect(resto[4]).toContain('350,00');
        // Quota dovuta € 700,00, versato € 500,00, da chiedere € 350,00: le cifre del piano.
        expect(piede()[2]).toContain('700,00');
        expect(piede()[3]).toContain('500,00');
        expect(piede()[4]).toContain('350,00');
    });

    test('con le righe di Elsa e di Ugo sulla stessa unità la quota dovuta è € 700,00, non € 1.400,00', () => {
        monta({ ...opzioni, righe: [r700('1:7', 7, 0), r700('1:9', 9, 50000)] });

        expect(pagina!.find('[data-testid="resto-dell-unita"]').exists()).toBe(false);
        expect(piede()[2]).toContain('700,00');
        expect(piede()[2]).not.toContain('1.400,00');
        expect(piede()[4]).toContain('350,00');
    });

    test('«l\'unità» € 200,00 e Ugo € 300,00: € 250,00 a testa, Ugo a zero con € 50,00 in eccesso, a Elsa € 250,00', () => {
        monta({ ...opzioni, righe: [r700('1:0', null, 20000), r700('1:9', 9, 30000)] });

        const [unita, ugo] = celle();
        expect(ugo[4]).toContain('350,00');
        expect(ugo[6]).toContain('50,00 in eccesso');
        expect(unita[6]).toContain('250,00');
        expect(piede()[2]).toContain('700,00');
        expect(piede()[4]).toContain('250,00');
    });

    test('con un buco fra Ugo ed Elsa i giorni senza titolare non si chiedono a nessuno: «l\'unità» € 100,00 sconta solo la parte di chi c\'è', () => {
        // Ugo fino al 30/06, Elsa dal 15/07, nel 2024 di 366 giorni: le parti del motore 182/366 e 170/366, e 14/366 senza titolare (€ 26,78).
        // Si chiedono € 700,00 − € 26,78 − € 100,00 = € 573,22, come il piano (€ 348,09 + € 325,13 − € 100,00).
        const tit = { 1: [{ ...TITOLARI[1][0], parti: { 24: 0.464481 } }, { ...TITOLARI[1][1], parti: { 24: 0.497268 } }] };
        monta({ ...opzioni, titolari: tit, senza_titolare: { 1: { 24: 0.038251 } }, righe: [r700('1:0', null, 10000)] });

        const senza = pagina!.find('[data-testid="senza-titolare-dell-unita"]');
        expect(senza.exists()).toBe(true);
        expect(senza.text()).toContain('Giorni senza titolare');
        expect(senza.text()).toContain('26,78');
        expect(celle()[0][4]).toContain('673,22');
        expect(piede()[2]).toContain('700,00');
        expect(piede()[4]).toContain('573,22');
    });

    test('«Ripartisci per millesimi» dà a un\'unità con due righe il peso dei suoi millesimi una volta sola', async () => {
        // Due unità da 500 millesimi; sull'Interno 1 Elsa e Ugo, sull'Interno 2 Bice. € 1.000,00 raccolti: € 500,00 per unità.
        const tit = { ...TITOLARI, 2: [{ id: 8, nome: 'Bice', tipologia: 'proprietario', quota: 100, chiusa_il: null, periodi: [], in_corso: true, parti: { 24: 1 } }] };
        monta({ ...opzioni, titolari: tit, righe: [r700('1:7', 7, 0), r700('1:9', 9, 0), { ...riga('2:8', 2, 8, 0), quota_lorda: 70000, quota_lorda_unita: 70000 }] });
        await pagina!.findAllComponents({ name: 'MoneyInput' })[0].vm.$emit('update:modelValue', '1000,00');
        await pagina!.findAll('button').find(b => b.text().includes('Ripartisci per millesimi'))!.trigger('click');
        await salva();

        expect(router.put.mock.calls[0][1].righe).toEqual([
            { immobile_id: 1, anagrafica_id: 7, gia_versato: 25000, data_versamento: null, a_chi: null, nota: null },
            { immobile_id: 1, anagrafica_id: 9, gia_versato: 25000, data_versamento: null, a_chi: null, nota: null },
            { immobile_id: 2, anagrafica_id: 8, gia_versato: 50000, data_versamento: null, a_chi: null, nota: null },
        ]);
    });
});

describe('Il giorno del versamento', () => {
    const NEL_TEMPO = { 1: [
        { dal: '2026-01-01', al: '2026-06-30', persone: [{ id: 7, nome: 'Ugo', quota: 100 }] },
        { dal: '2026-07-01', al: '2026-07-14', persone: [] },
        { dal: '2026-07-15', al: null, persone: [{ id: 9, nome: 'Elsa Quote', quota: 100 }] },
    ] };
    const conGiorno = (giorno: string | null) => [{ ...riga('1:0', 1, null, 30000), data_versamento: giorno }];

    test('la colonna «Data del versamento» viene dopo «Versato da», e il giorno parte con il salvataggio', async () => {
        monta({ righe: conGiorno('2026-09-10') as never, titolari_nel_tempo: NEL_TEMPO });
        const intestazioni = pagina!.findAll('th').map(t => t.text());
        expect(intestazioni.indexOf('Data del versamento')).toBe(intestazioni.indexOf('Versato da') + 1);
        expect(pagina!.get('[data-testid="data-versamento-1:0"]').text()).toContain('10/09/2026');

        await salva();
        expect(router.put.mock.calls[0][1].righe).toEqual([{ immobile_id: 1, anagrafica_id: null, gia_versato: 30000, data_versamento: '2026-09-10', a_chi: null, nota: null }]);
    });

    test('sotto la riga senza persona dice a chi va il versamento quel giorno', () => {
        monta({ righe: conGiorno('2026-09-10') as never, titolari_nel_tempo: NEL_TEMPO });
        const frase = pagina!.get('[data-testid="frase-del-giorno"]');
        expect(frase.text()).toBe('Va a Elsa Quote, titolare il 10/09/2026.');
        expect(frase.find('td.text-amber-700').exists()).toBe(false);
    });

    test('con più titolari dello stesso ruolo: va a loro per quote, e la frase c\'è anche prima del primo esercizio', () => {
        const due = { 1: [{ dal: '2019-01-01', al: null, persone: [{ id: 7, nome: 'Ugo', quota: 50, ruolo: 'proprietario' }, { id: 8, nome: 'Bea', quota: 50, ruolo: 'proprietario' }] }] };
        monta({ righe: conGiorno('2020-05-04') as never, titolari_nel_tempo: due });
        expect(pagina!.get('[data-testid="frase-del-giorno"]').text()).toBe('Va a Ugo e Bea, per quote: titolari il 04/05/2020.');
        expect(pagina!.find('[data-testid="a-chi-va"]').exists()).toBe(false);
    });

    test('usufrutto e nuda proprietà quel giorno: chiede a chi va, di serie a chi paga la voce, e manda la scelta e il perché', async () => {
        const usufrutto = { 1: [{ dal: '2019-01-01', al: null, persone: [{ id: 7, nome: 'Ugo', quota: 100, ruolo: 'usufruttuario' }, { id: 9, nome: 'Elsa', quota: 100, ruolo: 'nuda_proprietario' }] }] };
        monta({ righe: conGiorno('2026-09-10') as never, titolari_nel_tempo: usufrutto });
        const scelta = pagina!.get('[data-testid="a-chi-va"]');
        expect(scelta.text()).toContain('Quel giorno: Ugo (usufrutto) ed Elsa (nuda proprietà). A chi va?');
        expect(scelta.get('input[value="voce"]').element.checked).toBe(true);

        await scelta.get('input[value="quote"]').trigger('change');
        await pagina!.get('[data-testid="perche-a-chi"]').setValue('Versato dai due insieme');
        await salva();
        expect(router.put.mock.calls[0][1].righe).toEqual([{ immobile_id: 1, anagrafica_id: null, gia_versato: 30000, data_versamento: '2026-09-10', a_chi: 'quote', nota: 'Versato dai due insieme' }]);
    });

    test('il giorno senza titolare: la frase è ambra e dice che si divide per giorni', () => {
        monta({ righe: conGiorno('2026-07-05') as never, titolari_nel_tempo: NEL_TEMPO });
        const frase = pagina!.get('[data-testid="frase-del-giorno"]');
        expect(frase.text()).toBe('Il 05/07/2026 l\'unità non aveva un titolare: si divide per giorni.');
        expect(frase.find('td.text-amber-700').exists()).toBe(true);
    });

    test('senza il giorno, o con la persona, nessuna frase', () => {
        monta({ righe: conGiorno(null) as never, titolari_nel_tempo: NEL_TEMPO });
        expect(pagina!.find('[data-testid="frase-del-giorno"]').exists()).toBe(false);
        pagina!.unmount();
        monta({ righe: [{ ...riga('1:7', 1, 7, 30000), data_versamento: '2026-03-10' }] as never, titolari_nel_tempo: NEL_TEMPO });
        expect(pagina!.find('[data-testid="frase-del-giorno"]').exists()).toBe(false);
    });
});

describe('Il contributo con l\'accredito in cassa fuori da ogni esercizio', () => {
    const FRASE = 'Il 04/01/2027 non cade in nessun esercizio: il 2026 è finito il 31/12/2026. Apri il 2027 e registra di nuovo.';

    test('il rifiuto si legge nel riquadro sotto «Salva», una volta, e la cassa scelta resta', async () => {
        router.put.mockImplementationOnce((_u: string, _d: unknown, o?: { onError?: (e: Record<string, string>) => void; onFinish?: () => void }) => {
            o?.onError?.({ esercizio_da_aprire: FRASE });
            o?.onFinish?.();
        });
        monta();
        await salva();

        const riquadro = pagina!.find('[data-testid="rifiuto-esercizio-da-aprire"]');
        expect(riquadro.exists()).toBe(true);
        expect(riquadro.text()).toContain(FRASE);
        expect(toast).not.toHaveBeenCalled();
        expect(pagina!.text().split(FRASE).length - 1).toBe(1);

        // La dichiarazione della cassa era completa: il secondo invio la rimanda uguale, senza riaprire la finestra.
        await salva();
        expect(router.put).toHaveBeenCalledTimes(2);
        expect(router.put.mock.calls[1][1]).toMatchObject({ liquidita_stato: 'registrata_in_cassa', cassa_id: 9 });
        expect(pagina!.find('[data-testid="rifiuto-esercizio-da-aprire"]').exists()).toBe(false);
    });

    test('un altro errore resta nel messaggio di sempre, senza riquadro', async () => {
        router.put.mockImplementationOnce((_u: string, _d: unknown, o?: { onError?: (e: Record<string, string>) => void; onFinish?: () => void }) => {
            o?.onError?.({ cassa_id: 'La cassa scelta non è di questo condominio.' });
            o?.onFinish?.();
        });
        monta();
        await salva();

        expect(pagina!.find('[data-testid="rifiuto-esercizio-da-aprire"]').exists()).toBe(false);
        expect(toast).toHaveBeenCalledWith(expect.objectContaining({ description: 'La cassa scelta non è di questo condominio.' }));
    });
});

/**
 * 1.13.0-beta.2, il caso: voce «Lavori tetto», «Già versato» con «Vale per» 2027 e righe anche nel 2026; Verdi
 * € 500,00 scritto e non salvato, «Vale per» cambiato in 2026. Prima la pagina si riapriva e i € 500,00 si perdevano senza avviso; ora con righe non
 * salvate il cambio chiede prima, e senza righe non salvate riapre come prima.
 */
/**
 * Prova insieme del 09/12 (decisione 1225): «Rifacimento facciata», € 2.000,00 salvati per il 2025 e nessuna riga negli altri esercizi. «Vale per» 2026
 * teneva a video le righe del 2025 e «Salva» le scriveva anche nel 2026: € 4.000,00 di già versato per una raccolta sola. Ora la pagina si riapre con le
 * righe del 2026; da «Tutti gli esercizi» a un esercizio resta com'era (le righe si restringono, 1139).
 */
describe('«Vale per» verso un altro esercizio, con le righe salvate in uno solo', () => {
    test('righe salvate per il 2027 e nessun altro esercizio: «Vale per» 2026 riapre la pagina con il 2026, e «Salva» non manda le righe del 2027 per il 2026', async () => {
        monta({ vale_per: 27, vale_per_diversi: [] });

        await scegli(menuValePer(), 26);
        expect(router.get).toHaveBeenCalledTimes(1);
        expect(router.get.mock.calls[0][1]).toEqual({ vale_per: 26 });
        expect(router.put).not.toHaveBeenCalled();
    });

    test('con una riga cambiata e non salvata chiede prima, con la finestra del programma', async () => {
        monta({ vale_per: 27, vale_per_diversi: [] });
        await pagina!.findAllComponents({ name: 'MoneyInput' }).at(-1)!.vm.$emit('update:modelValue', '9.99');
        await flushPromises();

        await scegli(menuValePer(), 26);
        expect(router.get).not.toHaveBeenCalled();
        expect(document.body.querySelector('[data-testid="finestra"]')!.textContent!.replace(/\s+/g, ' ')).toContain('Cambiare esercizio senza salvare?');
        expect(scelto(menuValePer())).toBe('Esercizio 2027');
    });

    test('da «Tutti gli esercizi» a un esercizio non si riapre: salvando le righe si restringono a quello', async () => {
        monta({ vale_per: 'tutti', vale_per_diversi: [] });

        await scegli(menuValePer(), 26);
        expect(router.get).not.toHaveBeenCalled();
        await salva();
        expect(router.put.mock.calls[0][1].vale_per).toBe(26);
    });

    test('una voce senza già versato salvato: il menu cambia e basta, non c\'è niente da riaprire', async () => {
        monta({ vale_per: 27, vale_per_diversi: [], righe: RIGHE.map(r => ({ ...r, gia_versato: 0 })) });

        await scegli(menuValePer(), 26);
        expect(router.get).not.toHaveBeenCalled();
    });
});

describe('«Vale per» con righe non salvate chiede prima di riaprire la pagina', () => {
    const VERDI = [riga('4:8', 4, 8, 0)];
    const TITOLARI = { 4: [{ id: 8, nome: 'Verdi', tipologia: 'proprietario', quota: 100 }] };
    const finestra = () => document.body.querySelector('[data-testid="finestra"]');
    const pulsante = (testo: string) => [...document.body.querySelectorAll('[data-testid="finestra"] button')].find(b => b.textContent?.includes(testo)) as HTMLElement;
    async function scriviVerdi() {
        await pagina!.findAllComponents({ name: 'MoneyInput' }).at(-1)!.vm.$emit('update:modelValue', '500.00');
        await flushPromises();
    }

    test('Verdi € 500,00 non salvato e «Vale per» 2026: la finestra lo dice, il menu resta sul 2027; «Cambia senza salvare» riapre con il 2026', async () => {
        monta({ vale_per: 27, vale_per_diversi: ['Esercizio 2026'], righe: VERDI, titolari: TITOLARI });
        await scriviVerdi();

        await scegli(menuValePer(), 26);
        expect(router.get).not.toHaveBeenCalled();
        expect(finestra()).not.toBeNull();
        expect(finestra()!.textContent!.replace(/\s+/g, ' ')).toContain('Cambiare esercizio senza salvare?');
        expect(finestra()!.textContent!.replace(/\s+/g, ' ')).toContain('Con «Vale per» su «Esercizio 2026» la pagina si riapre con le righe di quell\'esercizio, e queste si perdono.');
        expect(scelto(menuValePer())).toBe('Esercizio 2027');

        pulsante('Cambia senza salvare').click();
        await flushPromises();
        expect(router.get).toHaveBeenCalledTimes(1);
        expect(router.get.mock.calls[0][1]).toEqual({ vale_per: 26 });
        expect(finestra()).toBeNull();
    });

    test('«Annulla» chiude la finestra: niente si riapre, i € 500,00 restano e «Salva» li manda per il 2027', async () => {
        monta({ vale_per: 27, vale_per_diversi: ['Esercizio 2026'], righe: VERDI, titolari: TITOLARI });
        await scriviVerdi();
        await scegli(menuValePer(), 26);

        pulsante('Annulla').click();
        await flushPromises();
        expect(finestra()).toBeNull();
        expect(router.get).not.toHaveBeenCalled();

        await salva();
        const corpo = router.put.mock.calls[0][1] as { vale_per: number; righe: { gia_versato: number }[] };
        expect(corpo.vale_per).toBe(27);
        expect(corpo.righe[0].gia_versato).toBe(50000);
    });

    test('senza righe non salvate «Vale per» riapre la pagina come prima; dopo un salvataggio riuscito anche', async () => {
        monta({ vale_per: 27, vale_per_diversi: ['Esercizio 2026'], righe: VERDI, titolari: TITOLARI });
        await scegli(menuValePer(), 26);
        expect(finestra()).toBeNull();
        expect(router.get).toHaveBeenCalledTimes(1);
        expect(router.get.mock.calls[0][1]).toEqual({ vale_per: 26 });
        pagina!.unmount();
        router.get.mockClear();

        // Scritto e salvato: le righe a video sono quelle salvate.
        monta({ vale_per: 27, vale_per_diversi: ['Esercizio 2026'], righe: VERDI, titolari: TITOLARI });
        await scriviVerdi();
        router.put.mockImplementationOnce((_u: string, _d: unknown, o?: { onSuccess?: () => void; onFinish?: () => void }) => { o?.onSuccess?.(); o?.onFinish?.(); });
        await salva();
        await scegli(menuValePer(), 26);
        expect(finestra()).toBeNull();
        expect(router.get).toHaveBeenCalledTimes(1);
    });

    test('senza righe di altri esercizi «Vale per» non riapre niente, e non chiede', async () => {
        monta({ vale_per: 27, vale_per_diversi: [], righe: VERDI, titolari: TITOLARI });
        await scriviVerdi();
        await scegli(menuValePer(), 26);
        expect(finestra()).toBeNull();
        expect(router.get).not.toHaveBeenCalled();
    });
});

describe('«Vale per» con un esercizio che non cambia più (la (h) della prova insieme della 1.13.0-beta.2)', () => {
    test('il 2025 bloccato si legge con il suo stato e non si sceglie, e nemmeno «Tutti gli esercizi» che lo comprende; il 2026 sì', () => {
        monta({ vale_per: 26, esercizi: [{ id: 25, nome: 'Esercizio 2025', stato: 'bloccato' }, { id: 26, nome: 'Esercizio 2026', stato: 'aperto' }] });
        const m = menuValePer();
        expect(vociDi(m).map(o => o.etichetta))
            .toEqual(['Esercizio 2025 · bloccato, non cambia più', 'Esercizio 2026', 'Tutti gli esercizi · comprende l\'«Esercizio 2025», bloccato']);
        const selezionabile = m.props('selectable') as (o: unknown) => boolean;
        expect(vociDi(m).map(o => selezionabile(o))).toEqual([false, true, false]);
    });

    test('un terminato si sceglie come prima', () => {
        monta({ vale_per: 26, esercizi: [{ id: 25, nome: 'Esercizio 2025', stato: 'terminato' }, { id: 26, nome: 'Esercizio 2026', stato: 'aperto' }] });
        const m = menuValePer();
        const selezionabile = m.props('selectable') as (o: unknown) => boolean;
        expect(vociDi(m).map(o => selezionabile(o))).toEqual([true, true, true]);
        expect(vociDi(m).map(o => o.etichetta)).toEqual(['Esercizio 2025', 'Esercizio 2026', 'Tutti gli esercizi']);
    });
});

/**
 * Coda 1234 (decisioni 1696 e 1705). «Banca Etrusca»: € 1.863,27 dichiarati per errore e corretti a € 1.683,27. La pagina dice prima di salvare di quanto si
 * muove la cassa; una cassa che una versione di prima ha lasciato diversa ha un avviso in alto.
 */
describe('la cassa segue il già versato', () => {
    const CASSE = [{ id: 9, nome: 'Banca Etrusca', tipo: 'banca', saldo_cents: 507372, is_utilizzabile_per_imprevisti: false }];
    const etrusca = (o: Partial<CassaDellaVoce> = {}): CassaDellaVoce => ({ cassa_id: 9, nome: 'Banca Etrusca', saldo_cents: 507372, accreditato: 186327, dichiarato: 186327, altri: 0, ...o });
    const testo = (id: string) => pagina!.find(`[data-testid="${id}"]`).exists() ? pagina!.get(`[data-testid="${id}"]`).text().replace(/\s+/g, ' ') : null;

    test('con gli importi salvati niente; corretto a € 1.683,27 dice «scende di € 180,00: da € 5.073,72 a € 4.893,72»', async () => {
        monta({ in_cassa: [etrusca()], casse: CASSE, righe: [riga('1:7', 1, 7, 186327)] });
        expect(testo('movimenti-della-cassa')).toBeNull();
        expect(testo('cassa-diversa')).toBeNull();

        await pagina!.findAllComponents({ name: 'MoneyInput' }).at(-1)!.vm.$emit('update:modelValue', '1683.27');
        await flushPromises();
        expect(testo('movimenti-della-cassa')).toBe('Con «Salva» la cassa «Banca Etrusca» scende di € 180,00: da € 5.073,72 a € 4.893,72.');
    });

    test('la cassa che va sotto zero: la riga sopra «Salva» lo dice prima, e dopo il messaggio è giallo e resta di più', async () => {
        monta({ in_cassa: [etrusca({ saldo_cents: 6327 })], casse: [{ ...CASSE[0], saldo_cents: 6327 }], righe: [riga('1:7', 1, 7, 186327)] });
        await pagina!.findAllComponents({ name: 'MoneyInput' }).at(-1)!.vm.$emit('update:modelValue', '1683.27');
        await flushPromises();
        expect(testo('movimenti-della-cassa')).toBe('Con «Salva» la cassa «Banca Etrusca» scende di € 180,00: da € 63,27 a − € 116,73, sotto zero.');

        await salva();
        const opzioni = router.put.mock.calls.at(-1)![2] as unknown as { onSuccess: (p?: unknown) => void };
        const text = 'La cassa «Banca Etrusca» scende di € 180,00 e va sotto zero: − € 116,73. Controlla le uscite già registrate.';
        opzioni.onSuccess({ props: { flash: { message: { type: 'warning', text } } } });
        expect(toast).toHaveBeenLastCalledWith(expect.objectContaining({ title: 'Salvato', description: text, duration: 20000, class: expect.stringContaining('bg-amber-50') }));
        opzioni.onSuccess({ props: { flash: { message: { type: 'success', text: 'Fatto.' } } } });
        expect(toast.mock.calls.at(-1)![0]).not.toHaveProperty('duration');
    });

    test('una cassa già sbagliata: l\'avviso dice di quanto, e che cosa fa «Salva»', () => {
        monta({ in_cassa: [etrusca({ saldo_cents: 675699, accreditato: 354654, dichiarato: 168327 })], casse: CASSE, righe: [riga('1:7', 1, 7, 168327)] });
        expect(testo('cassa-diversa')).toContain('«Banca Etrusca» ha € 1.863,27 in più del già versato di questa voce: ne sono entrati € 3.546,54, e il già versato è € 1.683,27.');
        expect(testo('cassa-diversa')).toContain('annulla prima quella registrazione');
        expect(testo('movimenti-della-cassa')).toBe('Con «Salva» la cassa «Banca Etrusca» scende di € 1.863,27: da € 6.756,99 a € 4.893,72.');
    });

    test('finché manca la risposta «dove sono questi soldi?» la riga sopra «Salva» non c\'è: lo chiede la finestra', () => {
        monta({ liquidita_stato: null, in_cassa: [], casse: CASSE, righe: [riga('1:7', 1, 7, 168327)] });
        expect(testo('movimenti-della-cassa')).toBeNull();
    });

    test('dopo il salvataggio il messaggio è quello del server, con la cassa', async () => {
        monta({ in_cassa: [etrusca()], casse: CASSE, righe: [riga('1:7', 1, 7, 186327)] });
        await salva();
        const opzioni = router.put.mock.calls[0][2] as unknown as { onSuccess: (p?: unknown) => void };
        opzioni.onSuccess({ props: { flash: { message: { text: 'La cassa «Banca Etrusca» scende di € 180,00, a € 4.893,72.' } } } });
        expect(toast).toHaveBeenLastCalledWith(expect.objectContaining({ title: 'Salvato', description: 'La cassa «Banca Etrusca» scende di € 180,00, a € 4.893,72.' }));
        opzioni.onSuccess();
        expect(toast).toHaveBeenLastCalledWith(expect.objectContaining({ description: 'Contributi già versati aggiornati.' }));
    });
});
