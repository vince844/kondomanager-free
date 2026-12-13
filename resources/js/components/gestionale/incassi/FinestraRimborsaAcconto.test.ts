// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Rimborsa l'acconto di …» (Coda 1078, bozza 3), con i dati della forma esatta del server: la cassa (una sola è già scelta), l'importo che parte dal saldo
 * e non lo supera, la data del bonifico con il campo del giorno del programma, il piede con la cassa da cui esce il denaro. L'errore del server sulla
 * chiave «acconto» sta nel riquadro arancio. Con un acconto di due parti (decisione 1365 (2)) la finestra propone la divisione, prima l'acconto utile, e
 * l'amministratore la cambia con la casella «Di cui dall'acconto per il 2027», che segue l'importo finché non la tocca.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { nextTick, reactive } from 'vue';
import CampoGiorno from '@/components/CampoGiorno.vue';
import { centesimiDaImporto } from '@/lib/gestionale/pianiRate/totaliPerTipo';

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const axiosGet = vi.fn();
vi.mock('axios', () => ({ default: { get: (...a: unknown[]) => axiosGet(...a) } }));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (nome: string) => nome }) }));
let modulo: any = null;
vi.mock('@inertiajs/vue3', () => ({
    useForm: (dati: Record<string, unknown>) => {
        modulo = reactive({ ...dati, errors: {}, processing: false, clearErrors: vi.fn(), reset: vi.fn(), post: vi.fn(), transform: vi.fn() });
        return modulo;
    },
}));
(globalThis as unknown as { route: unknown }).route = (nome: string, p: Record<string, unknown> = {}) => `/${nome}?${Object.values(p).join('-')}`;

const Finestra = (await import('./FinestraRimborsaAcconto.vue')).default;

const dati = (extra: Record<string, unknown> = {}) => ({
    persona: { id: 2020, nome: 'Paola Galli' },
    acconto: { gestione_id: 1293, gestione: 'Cortile', saldo: 8000, anno_dopo: 0, utile: 8000, data: '2026-05-12', data_formattata: '12/05/2026', senza_quote: true },
    destinazioni: [],
    casse: [{ id: 7, nome: 'Conto corrente condominiale', tipo: 'banca', saldo: 1165000 }],
    oggi: '2026-12-12',
    rifiuto_sposta: 'Paola Galli non ha quote in nessun\'altra gestione aperta: puoi solo rimborsare.',
    ...extra,
});

let w: VueWrapper | null = null;
const monta = async (risposta: unknown) => {
    axiosGet.mockResolvedValue({ data: risposta });
    w = mount(Finestra, { attachTo: document.body, props: { open: true, condominioId: 302, anagraficaId: 2020, gestioneId: 1293 } });
    await flushPromises();
};
afterEach(() => { w?.unmount(); w = null; axiosGet.mockReset(); document.body.innerHTML = ''; });
const pulito = (t: string | null | undefined) => (t ?? '').replace(/\s+/g, ' ').trim();
const uno = (id: string) => document.body.querySelector<HTMLElement>(`[data-testid="${id}"]`);
const testo = (id: string) => pulito(uno(id)?.textContent);
const conferma = () => uno('rimborsa-conferma') as HTMLButtonElement;

describe('il rimborso dell\'acconto', () => {
    test('legge i dati dalla rotta della finestra; titolo e sottotitolo come nella bozza', async () => {
        await monta(dati());
        expect(axiosGet).toHaveBeenCalledWith('/gestionale.anagrafiche.acconti.finestra?302-2020-1293');
        expect(pulito(document.body.querySelector('[role="dialog"] h2')?.textContent)).toBe('Rimborsa l\'acconto di Paola Galli');
        expect(testo('rimborsa-sottotitolo')).toBe('€ 80,00 nella gestione Cortile, dove non ha quote. Versato il 12/05/2026.');
    });

    test('con una cassa sola è già scelta; l\'importo parte dal saldo; il piede dice da dove esce il denaro; il pulsante porta la cifra', async () => {
        await monta(dati());
        expect(modulo.cassa_id).toBe(7);
        expect(centesimiDaImporto(modulo.importo)).toBe(8000);
        expect(testo('rimborsa-massimo')).toBe('Al massimo € 80,00');
        expect(testo('rimborsa-riepilogo')).toBe('Dal conto corrente escono € 80,00');
        expect(pulito(conferma().textContent)).toBe('Rimborsa € 80,00');
        expect(conferma().disabled).toBe(false);
        expect(testo('rimborsa-aiuto-cassa')).toBe('Il bonifico a Paola Galli lo fai dalla banca: qui si registra l\'uscita, nella gestione Cortile.');
    });

    test('un importo oltre il saldo spegne il pulsante; uno più piccolo cambia il piede', async () => {
        await monta(dati());
        modulo.importo = '30,00';
        await nextTick();
        expect(testo('rimborsa-riepilogo')).toBe('Dal conto corrente escono € 30,00');
        expect(conferma().disabled).toBe(false);
        modulo.importo = '80,01';
        await nextTick();
        expect(conferma().disabled).toBe(true);
    });

    test('con più casse nessuna è scelta e il pulsante resta spento finché non si sceglie', async () => {
        await monta(dati({ casse: [{ id: 7, nome: 'Banca', tipo: 'banca', saldo: 100000 }, { id: 8, nome: 'Contanti', tipo: 'contanti', saldo: 5000 }] }));
        expect(modulo.cassa_id).toBeNull();
        expect(conferma().disabled).toBe(true);
        expect(testo('rimborsa-riepilogo')).toBe('Scegli la cassa da cui esce il denaro');
    });

    test('dalla cassa contanti il piede e l\'aiuto lo dicono: «Dalla cassa contanti escono», «lo dai in contanti»', async () => {
        await monta(dati({ casse: [{ id: 7, nome: 'Banca', tipo: 'banca', saldo: 100000 }, { id: 8, nome: 'Contanti', tipo: 'contanti', saldo: 5000 }] }));
        modulo.cassa_id = 8;
        await nextTick();
        expect(testo('rimborsa-riepilogo')).toBe('Dalla cassa contanti escono € 80,00');
        expect(testo('rimborsa-aiuto-cassa')).toContain('Il denaro a Paola Galli lo dai in contanti: qui si registra l\'uscita');
    });

    test('la data è il campo del giorno del programma, «Data del bonifico», con oggi; niente campo del browser', async () => {
        await monta(dati());
        expect(w!.findComponent(CampoGiorno).exists()).toBe(true);
        expect(document.body.querySelector('input[type="date"]')).toBeNull();
        expect(testo('rimborsa-data')).toBe('12/12/2026');
        expect(pulito(document.body.textContent)).toContain('Data del bonifico');
        expect(modulo.giorno).toBe('2026-12-12');
    });

    test('«Rimborsa» manda cassa, importo, data e nota alla rotta del rimborso, e a fatto chiude la finestra', async () => {
        await monta(dati());
        conferma().click();
        await nextTick();
        const [url, opzioni] = modulo.post.mock.calls[0];
        expect(url).toBe('/gestionale.anagrafiche.acconti.rimborsa?302-2020-1293');
        opzioni.onSuccess();
        expect(w!.emitted('update:open')?.at(-1)).toEqual([false]);
    });

    test('il rifiuto del server sulla chiave «acconto» sta nel riquadro arancio; l\'errore di un campo in rosso sotto il campo', async () => {
        await monta(dati());
        modulo.errors = { acconto: 'Il saldo dell\'acconto è cambiato.', importo: 'L\'importo supera il saldo.' };
        await nextTick();
        expect(testo('rimborsa-rifiuto-del-server')).toBe('Il saldo dell\'acconto è cambiato.');
        expect(uno('rimborsa-rifiuto-del-server')!.className).toContain('border-amber-200');
        expect(uno('errore-importo')!.className).toContain('text-rose-700');
    });

    test('con una parte sola niente casella della divisione, e il modulo non la manda', async () => {
        await monta(dati());
        expect(uno('rimborsa-di-cui-anno-dopo')).toBeNull();
        expect(pulito(document.body.textContent)).not.toContain('Da quale acconto');
        const [trasforma] = modulo.transform.mock.calls[0];
        expect(Object.keys(trasforma({ ...modulo }))).not.toContain('di_cui_anno_dopo');
    });

    test('segue lo standard: gruppi, pulsanti da 30 px, tema scuro, importo e data uno sotto l\'altro sul telefono', async () => {
        await monta(dati());
        const corpo = pulito(document.body.textContent);
        ['Da dove esce', 'Quanto e quando', 'Nota (facoltativa)'].forEach((t) => expect(corpo).toContain(t));
        expect(conferma().className).toContain('h-[30px]');
        expect(document.body.querySelector('[class*="dark:"]')).not.toBeNull();
        expect(uno('rimborsa-data')!.closest('.grid')!.className).toContain('grid-cols-1 gap-3 sm:grid-cols-2');
    });
});

/** Bianchi, nella Gestione ordinaria: € 100,00 di acconto utile e € 50,00 versati per le rate del 2027. */
const dueParti = (extra: Record<string, unknown> = {}) => dati({
    persona: { id: 2021, nome: 'Bianchi' },
    acconto: { gestione_id: 1290, gestione: 'Gestione ordinaria', saldo: 15000, anno_dopo: 5000, utile: 10000, anno_seguente: '2027', data: '2026-06-10',
        data_formattata: '10/06/2026', senza_quote: false },
    rifiuto_sposta: null,
    ...extra,
});
const diCui = () => centesimiDaImporto(modulo.di_cui_anno_dopo);

describe('il rimborso di un acconto di due parti: la finestra propone, l\'amministratore decide', () => {
    test('la casella «Di cui dall\'acconto per il 2027» parte dalla proposta e segue l\'importo finché non la tocchi', async () => {
        await monta(dueParti());
        const corpo = pulito(document.body.textContent);
        expect(corpo).toContain('Da quale acconto');
        expect(corpo).toContain('Di cui dall\'acconto per il 2027');
        expect(testo('rimborsa-parti')).toBe('Ha € 100,00 di acconto utile e € 50,00 per il 2027.');
        // Il saldo intero: tutti e due.
        expect(diCui()).toBe(5000);
        expect(testo('rimborsa-divisione')).toBe('€ 100,00 dall\'acconto utile e € 50,00 da quello per il 2027');
        expect(testo('rimborsa-consiglio')).toBe('Consigliato: prima l\'acconto utile, poi quello per il 2027. Se vuoi, cambia la cifra.');

        modulo.importo = '120,00';
        await flushPromises();
        expect(diCui()).toBe(2000);
        expect(testo('rimborsa-divisione')).toBe('€ 100,00 dall\'acconto utile e € 20,00 da quello per il 2027');
        expect(conferma().disabled).toBe(false);

        modulo.importo = '60,00';
        await flushPromises();
        expect(diCui()).toBe(0);
        expect(testo('rimborsa-divisione')).toBe('€ 60,00 dall\'acconto utile, niente da quello per il 2027');
    });

    test('la casella cambiata resta com\'è quando cambia l\'importo, e il consiglio dice la proposta', async () => {
        await monta(dueParti());
        modulo.importo = '120,00';
        await flushPromises();
        modulo.di_cui_anno_dopo = '50,00';
        await flushPromises();
        expect(testo('rimborsa-divisione')).toBe('€ 70,00 dall\'acconto utile e € 50,00 da quello per il 2027');
        expect(testo('rimborsa-consiglio')).toBe('Consigliato: € 100,00 dall\'acconto utile e € 20,00 da quello per il 2027.');
        expect(conferma().disabled).toBe(false);

        modulo.importo = '110,00';
        await flushPromises();
        expect(diCui()).toBe(5000);
        expect(testo('rimborsa-divisione')).toBe('€ 60,00 dall\'acconto utile e € 50,00 da quello per il 2027');
    });

    test('una divisione fuori dai limiti spegne il pulsante e dice che cosa fare, in rosso', async () => {
        await monta(dueParti());
        modulo.importo = '120,00';
        await flushPromises();

        modulo.di_cui_anno_dopo = '60,00';
        await flushPromises();
        expect(conferma().disabled).toBe(true);
        expect(testo('errore-di-cui')).toBe('Dall\'acconto per il 2027 puoi rimborsare al massimo € 50,00: è quanto ne resta.');
        expect(uno('errore-di-cui')!.className).toContain('text-rose-700');
        expect(uno('rimborsa-divisione')).toBeNull();

        modulo.di_cui_anno_dopo = '0,00';
        await flushPromises();
        expect(conferma().disabled).toBe(true);
        expect(testo('errore-di-cui')).toBe('Dall\'acconto utile puoi rimborsare al massimo € 100,00: scrivi almeno € 20,00 da quello per il 2027.');
    });

    test('il clic manda anche quanto viene dall\'acconto per il 2027: la proposta, o la cifra cambiata', async () => {
        await monta(dueParti());
        const [trasforma] = modulo.transform.mock.calls[0];
        const inviato = () => trasforma({ cassa_id: modulo.cassa_id, importo: modulo.importo, giorno: modulo.giorno, nota: modulo.nota, di_cui_anno_dopo: modulo.di_cui_anno_dopo });
        modulo.importo = '120,00';
        await flushPromises();
        conferma().click();
        await nextTick();
        expect(modulo.post).toHaveBeenCalledTimes(1);
        expect(inviato()).toEqual({ cassa_id: 7, importo: '120,00', data: '2026-12-12', nota: '', di_cui_anno_dopo: '20,00' });

        modulo.di_cui_anno_dopo = '50,00';
        await flushPromises();
        expect(inviato()).toEqual({ cassa_id: 7, importo: '120,00', data: '2026-12-12', nota: '', di_cui_anno_dopo: '50,00' });

        // La casella vuota vale zero: parte la cifra, non il vuoto, che il server leggerebbe come «non scelto».
        modulo.importo = '60,00';
        modulo.di_cui_anno_dopo = '';
        await flushPromises();
        expect(testo('rimborsa-divisione')).toBe('€ 60,00 dall\'acconto utile, niente da quello per il 2027');
        expect(inviato()).toMatchObject({ importo: '60,00', di_cui_anno_dopo: '0,00' });
    });

    test('il rifiuto del server sulla divisione sta in rosso sotto la casella', async () => {
        await monta(dueParti());
        modulo.errors = { di_cui_anno_dopo: 'Scegli quanto del rimborso viene dall\'acconto per il 2027: Bianchi ha € 100,00 di acconto utile e € 50,00 per il 2027.' };
        await nextTick();
        expect(testo('errore-di-cui')).toBe('Scegli quanto del rimborso viene dall\'acconto per il 2027: Bianchi ha € 100,00 di acconto utile e € 50,00 per il 2027.');
        expect(uno('rimborsa-rifiuto-del-server')).toBeNull();
    });

    test('senza l\'anno dal server la frase dice «per l\'anno dopo»', async () => {
        await monta(dueParti({ acconto: { ...dueParti().acconto, anno_seguente: null } }));
        expect(testo('rimborsa-parti')).toBe('Ha € 100,00 di acconto utile e € 50,00 per l\'anno dopo.');
        expect(pulito(document.body.textContent)).toContain('Di cui dall\'acconto per l\'anno dopo');
    });
});
