// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Spese del ritardo»: una spesa per il ritardo senza fattura, a una persona o a tante. La finestra ha il titolo fisso e sotto la persona con l'unità; la
 * spesa si sceglie in una barra a scelte, la base e la gestione e la voce nei menu del programma, la scadenza nel calendario; il piede dice quanto si
 * addebita. Niente è già scelto (il tipo, la base, la voce); gli avvisi della coppia tipo e base vengono dalla tabella del server e non bloccano; chi non ha
 * un'unità lo dice; la richiesta ha una voce per persona con la sua unità; un errore del server va sotto il suo campo.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { giornoMostrato, scegliIlGiorno } from '@/components/campoGiornoDiProva';

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const axiosGet = vi.fn();
const axiosPost = vi.fn();
vi.mock('axios', () => ({ default: { get: (...a: unknown[]) => axiosGet(...a), post: (...a: unknown[]) => axiosPost(...a) } }));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (nome: string) => nome }) }));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;

const Finestra = (await import('./AddebitaSpesaDialog.vue')).default;

const AVVISO = 'Le spese della causa si addebitano con la condanna alle spese: controlla la base.';
const TIPI = [
    { valore: 'sollecito', nome: 'Spese di sollecito' }, { valore: 'legali_stragiudiziali', nome: 'Spese legali prima della causa' },
    { valore: 'legali_giudiziali', nome: 'Spese legali della causa' }, { valore: 'altro', nome: 'Altra spesa' },
];
const proposta = {
    persone: [
        { anagrafica_id: 1, nome: 'Neri', immobile_id: 5, unita: 'U1', perche: null },
        { anagrafica_id: 2, nome: 'Bianchi', immobile_id: 6, unita: 'U2', perche: null },
        { anagrafica_id: 9, nome: 'Ines', immobile_id: null, unita: null, perche: 'Non è proprietario, nudo proprietario o usufruttuario di un\'unità di questo condominio: la spesa non va a lui.' },
    ],
    dove: { proposta: 2, scelte: [{ gestione_id: 2, esercizio_id: 1, nome: 'Ordinaria 2026 (Esercizio 2026)', voci: [{ id: 40, nome: 'Interessi di mora', entrata: true }, { id: 41, nome: 'Spese postali', entrata: false }] }] },
    tipi: TIPI,
    basi: [{ valore: 'delibera', nome: 'una delibera dell\'assemblea' }, { valore: 'nessuna', nome: 'nessuna' }, { valore: 'provvedimento', nome: 'un provvedimento del giudice' }],
    avvisi: { sollecito: { delibera: [], nessuna: [], provvedimento: [] }, legali_giudiziali: { delibera: [AVVISO], nessuna: [AVVISO], provvedimento: [] } },
    oggi: '2026-06-10',
};
const unaPersona = { ...proposta, persone: [proposta.persone[0]] };

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; axiosGet.mockReset(); axiosPost.mockReset(); document.body.innerHTML = ''; });
const corpo = () => document.body;
const pulito = (t: string | null | undefined) => (t ?? '').replace(/\s+/g, ' ').trim();
const uno = (testid: string) => corpo().querySelector<HTMLElement>(`[data-testid="${testid}"]`);
const testoDi = (testid: string) => pulito(uno(testid)?.textContent);
const registra = () => uno('registra-spesa') as HTMLButtonElement;
const scegli = async (gruppo: string, valore: string) => {
    const el = corpo().querySelector<HTMLInputElement>(`[data-testid="${gruppo}"] input[value="${valore}"]`)!;
    el.checked = true;
    el.dispatchEvent(new Event('change'));
    await flushPromises();
};
/** Una voce di un menu del programma (`v-select`): il menu si apre e si fa clic sulla voce con quel testo. L'elenco è appeso al documento. */
const nelMenu = async (testid: string, testo: string) => {
    const menu = uno(testid)!.querySelector('.v-select') as HTMLElement;
    menu.querySelector('.vs__search')!.dispatchEvent(new FocusEvent('focus'));
    await flushPromises();
    ([...corpo().querySelectorAll('.vs__dropdown-option')].find((o) => pulito(o.textContent) === testo) as HTMLElement).click();
    await flushPromises();
    menu.querySelector('.vs__search')!.dispatchEvent(new FocusEvent('blur'));
    await flushPromises();
};
const scrivi = async (testid: string, valore: string) => {
    const el = uno(testid) as HTMLInputElement;
    el.value = valore;
    el.dispatchEvent(new Event('input'));
    el.dispatchEvent(new Event('change'));
    await flushPromises();
};
const apri = async (dati: unknown = unaPersona, props: Record<string, unknown> = {}) => {
    axiosGet.mockResolvedValue({ data: dati });
    w = mount(Finestra, { attachTo: document.body, props: { open: true, condominioId: 3, persone: [1], ...props } });
    await flushPromises();
};
const compila = async () => {
    await scegli('tipo', 'sollecito');
    await nelMenu('base', 'Nessuna');
    await scrivi('importo', '8,50');
    await nelMenu('voce', 'Spese postali');
};

describe('la forma della finestra', () => {
    test('il titolo «Spese del ritardo», sotto la persona con la sua unità, e per una persona sola nessun elenco', async () => {
        await apri();
        expect(testoDi('titolo-finestra')).toBe('Spese del ritardo');
        expect(testoDi('a-chi')).toBe('A Neri · U1');
        expect(uno('persone-spesa')).toBeNull();
        // I tre gruppi, nell'ordine.
        expect([...corpo().querySelectorAll('[data-testid="titolo-gruppo"]')].map((t) => pulito(t.textContent))).toEqual(['La spesa', 'Su che cosa si fonda', 'Dove va il denaro']);
        // Il piede con «Annulla» e «Addebita la spesa», spento finché non è pronto.
        expect(testoDi('annulla-spesa')).toBe('Annulla');
        expect(pulito(registra().textContent)).toBe('Addebita la spesa');
        expect(registra().disabled).toBe(true);
        // Ancorata in alto, con il corpo che scorre dentro.
        const finestra = uno('finestra-spesa')!;
        expect(finestra.className).toContain('top-[5vh]');
        expect(finestra.className).toContain('translate-y-0');
        // Niente campi del browser: la scadenza è il campo del giorno, i menu sono quelli del programma.
        expect(finestra.querySelector('input[type="date"]')).toBeNull();
        expect(finestra.querySelector('select')).toBeNull();
        expect(finestra.innerHTML).not.toContain('rounded-full');
    });

    test('la spesa in una barra a scelte: le etichette corte, il nome intero nel title e per chi legge con lo schermo; la riga di «Nuovo addebito»', async () => {
        await apri();
        const barra = uno('tipo')!;
        const scelte = [...barra.querySelectorAll('label')];
        expect(scelte.map((s) => pulito(s.textContent))).toEqual(['Sollecito', 'Legali prima', 'Legali in causa', 'Altra spesa']);
        expect(scelte.map((s) => s.getAttribute('title'))).toEqual(TIPI.map((t) => t.nome));
        expect(scelte.map((s) => s.querySelector('input')!.getAttribute('aria-label'))).toEqual(TIPI.map((t) => t.nome));
        expect(barra.querySelector('input:checked')).toBeNull();
        expect(testoDi('gia-fatturata')).toBe('Se è già in una fattura sull\'unità, usa «Nuovo addebito».');

        await scegli('tipo', 'legali_giudiziali');
        // La scelta attiva è in nero.
        const attiva = corpo().querySelector<HTMLInputElement>('[data-testid="tipo"] input[value="legali_giudiziali"]')!.closest('label')!;
        expect(attiva.classList.contains('bg-slate-900')).toBe(true);
        expect(scelte[0].classList.contains('bg-slate-900')).toBe(false);
        // La causale proposta segue la scelta, con il nome intero.
        expect((uno('causale') as HTMLInputElement).value).toBe('Spese legali della causa');
    });

    test('con un tipo che il programma non conosce la barra non si rompe: ha il suo nome', async () => {
        await apri({ ...unaPersona, tipi: [...TIPI, { valore: 'notifica', nome: 'Spese di notifica' }] });
        expect([...uno('tipo')!.querySelectorAll('label')].map((s) => pulito(s.textContent))).toEqual(['Sollecito', 'Legali prima', 'Legali in causa', 'Altra spesa', 'Spese di notifica']);
    });

    test('la scadenza è il campo del giorno, di serie oggi, e si sceglie dal calendario', async () => {
        await apri();
        expect(giornoMostrato(uno('scadenza')!)).toBe('10/06/2026');
        await compila();
        await scegliIlGiorno(uno('scadenza')!, '2026-06-25');
        axiosPost.mockResolvedValueOnce({ data: { rate: [7], messaggio: 'Addebito registrato: € 8,50.' } });
        registra().click();
        await flushPromises();
        expect(axiosPost.mock.calls[0][1].voci[0].scadenza).toBe('2026-06-25');
    });

    test('il piede dice quanto si addebita e a chi, con la cifra scritta', async () => {
        await apri();
        expect(testoDi('riepilogo-spesa')).toBe('Un addebito a Neri');
        await scrivi('importo', '8,50');
        expect(testoDi('riepilogo-spesa')).toBe('Un addebito di € 8,50 a Neri');
        await scrivi('importo', '1.250');
        // Come il server: senza virgola un numero è già in euro.
        expect(testoDi('riepilogo-spesa')).toBe('Un addebito di € 1,25 a Neri');
        await scrivi('importo', '1.250,00');
        expect(testoDi('riepilogo-spesa')).toBe('Un addebito di € 1.250,00 a Neri');
    });

    test('«Annulla» chiude', async () => {
        await apri();
        uno('annulla-spesa')!.click();
        await flushPromises();
        expect(w!.emitted('update:open')).toEqual([[false]]);
    });
});

describe('le spese per il ritardo', () => {
    test('niente è già scelto; gli avvisi della coppia; la causale dal tipo; una voce per persona con la sua unità, e chi non ha un\'unità resta fuori', async () => {
        axiosGet.mockResolvedValue({ data: proposta });
        w = mount(Finestra, { attachTo: document.body, props: { open: true, condominioId: 3, persone: [1, 2, 9] } });
        await flushPromises();
        expect(axiosGet.mock.calls[0][1]).toEqual({ params: { persone: [1, 2, 9] } });
        expect(testoDi('a-chi')).toBe('A 2 persone: una rata ciascuna, la stessa cifra');
        expect(testoDi('persone-spesa')).toContain('A chi va');
        expect(testoDi('persone-spesa')).toContain('Neri · U1');
        expect(testoDi('persone-spesa')).toContain('Bianchi · U2');
        expect(testoDi('senza-unita')).toContain('Ines:');
        expect(registra().disabled).toBe(true);
        expect(pulito(registra().textContent)).toBe('Addebita la spesa');
        expect(testoDi('riepilogo-spesa')).toBe('2 addebiti, una rata per persona');
        expect(testoDi('etichetta-importo')).toBe('Importo per persona');

        await scegli('tipo', 'legali_giudiziali');
        await nelMenu('base', 'Nessuna');
        expect([...corpo().querySelectorAll('[data-testid="avviso"]')].map((a) => pulito(a.textContent))).toEqual([AVVISO]);
        expect((uno('causale') as HTMLInputElement).value).toBe('Spese legali della causa');
        await nelMenu('base', 'Un provvedimento del giudice');
        expect(corpo().querySelectorAll('[data-testid="avviso"]')).toHaveLength(0);

        await scrivi('importo', '25,00');
        await scrivi('riferimento', 'sentenza n. 123/2026');
        expect(testoDi('riepilogo-spesa')).toBe('2 addebiti di € 25,00: in tutto € 50,00');
        expect(testoDi('base-si-legge')).toBe('Si legge nell\'addebito; non blocca niente.');
        // La gestione e la voce con i menu del programma; il menu della voce dice «(entrata)» per una voce di entrata, e all'apertura nessun menu è aperto.
        expect(corpo().querySelectorAll('.vs--open')).toHaveLength(0);
        expect(pulito(corpo().querySelector('[data-testid="gestione"] .vs__selected')?.textContent)).toBe('Ordinaria 2026 (Esercizio 2026)');
        await nelMenu('voce', 'Spese postali');
        expect(pulito(corpo().querySelector('[data-testid="voce"] .vs__selected')?.textContent)).toBe('Spese postali');
        expect(registra().disabled).toBe(false);
        axiosPost.mockResolvedValueOnce({ data: { rate: [7, 8], messaggio: '2 addebiti registrati: € 50,00.' } });
        registra().click();
        await flushPromises();
        expect(axiosPost.mock.calls[0][1]).toEqual({ gestione_id: 2, esercizio_id: 1, voci: [1, 2].map((id) => ({
            anagrafica_id: id, immobile_id: id === 1 ? 5 : 6, importo: '25,00', causale: 'Spese legali della causa', scadenza: '2026-06-10', natura: 'accessorio',
            tipo_accessorio: 'legali_giudiziali', base: 'provvedimento', riferimento: 'sentenza n. 123/2026', conto_id: 41,
        })) });
        expect(testoDi('esito')).toBe('2 addebiti registrati: € 50,00.');
        expect(w.emitted('fatto')).toHaveLength(1);
    });

    test('tutte le persone dei filtri: il server le rilegge', async () => {
        axiosGet.mockResolvedValue({ data: unaPersona });
        w = mount(Finestra, { attachTo: document.body, props: { open: true, condominioId: 3, persone: null, filtri: { mai_scritto: 1 } } });
        await flushPromises();
        expect(axiosGet.mock.calls[0][1]).toEqual({ params: { tutte: 1, filtri: { mai_scritto: 1 } } });
        expect(testoDi('a-chi')).toBe('A Neri · U1');
    });

    test('senza un esercizio aperto che contiene oggi lo dice, e non si addebita', async () => {
        await apri({ ...unaPersona, dove: { proposta: null, scelte: [] } });
        expect(testoDi('senza-esercizio')).toContain('Non c\'è un esercizio aperto che contiene oggi');
        expect(registra().disabled).toBe(true);
    });
});

describe('gli errori sotto il campo giusto', () => {
    const prova = async (errors: Record<string, string[]>, status = 422) => {
        await apri();
        await compila();
        axiosPost.mockRejectedValueOnce({ response: { status, data: { message: Object.values(errors)[0][0], errors } } });
        registra().click();
        await flushPromises();
    };

    test('un errore di un campo della richiesta va sotto il suo campo, con l\'icona, e non si ripete in fondo', async () => {
        await prova({ 'voci.0.causale': ['La causale è troppo lunga.'] });
        const errore = uno('errore-causale')!;
        expect(pulito(errore.textContent)).toBe('La causale è troppo lunga.');
        expect(errore.querySelector('svg')).not.toBeNull();
        expect(uno('errore')).toBeNull();
    });

    test('le frasi del servizio vanno sotto il campo di cui parlano', async () => {
        for (const [frase, campo] of [
            ['Scrivi l\'importo dell\'addebito, più di zero.', 'importo'],
            ['La voce «Spese postali» non ha una tabella millesimale: il denaro versato non si dividerebbe nel conguaglio.', 'voce'],
            ['L\'esercizio «Esercizio 2026», bloccato, non cambia più: l\'addebito si registra nell\'esercizio in corso.', 'gestione'],
            ['Scegli la base della spesa: la legge, il regolamento, una delibera, un provvedimento del giudice o nessuna.', 'base'],
        ] as const) {
            await prova({ addebiti: [frase] });
            expect(pulito(uno(`errore-${campo}`)?.textContent), campo).toBe(frase);
            expect(uno('errore'), campo).toBeNull();
            w!.unmount();
            w = null;
            document.body.innerHTML = '';
        }
    });

    test('un errore che non è di un campo resta in fondo', async () => {
        await prova({ addebiti: ['Mancano i conti contabili «Crediti verso condomini» o «Gestione rate»: l\'addebito non si scrive.'] });
        expect(testoDi('errore')).toBe('Mancano i conti contabili «Crediti verso condomini» o «Gestione rate»: l\'addebito non si scrive.');
        expect(corpo().querySelectorAll('[data-testid^="errore-"]')).toHaveLength(0);
    });

    test('senza permesso o senza risposta, la frase di sempre in fondo', async () => {
        await apri();
        await compila();
        axiosPost.mockRejectedValueOnce({ response: { status: 500, data: {} } });
        registra().click();
        await flushPromises();
        expect(testoDi('errore')).toBe('La spesa non è stata addebitata. Riprova.');
    });
});

describe('dopo un addebito riuscito', () => {
    test('con i campi ancora pieni il pulsante si spegne finché non cambi qualcosa, e «Annulla» diventa «Chiudi»', async () => {
        await apri();
        await compila();
        axiosPost.mockResolvedValue({ data: { rate: [7], messaggio: 'Addebito registrato: € 8,50.' } });
        registra().click();
        await flushPromises();
        expect(testoDi('esito')).toBe('Addebito registrato: € 8,50.');
        expect((uno('importo') as HTMLInputElement).value).toBe('8,50');
        expect(registra().disabled).toBe(true);
        expect(testoDi('annulla-spesa')).toBe('Chiudi');
        registra().click();
        await flushPromises();
        expect(axiosPost).toHaveBeenCalledTimes(1);

        // Cambiato l'importo, è un addebito nuovo.
        await scrivi('importo', '12,00');
        expect(registra().disabled).toBe(false);
        expect(testoDi('annulla-spesa')).toBe('Annulla');
        // Tornato com'era appena registrato, si spegne di nuovo.
        await scrivi('importo', '8,50');
        expect(registra().disabled).toBe(true);
        // Anche una scelta nella barra o in un menu è un cambio.
        await scegli('tipo', 'legali_giudiziali');
        expect(registra().disabled).toBe(false);

        uno('annulla-spesa')!.click();
        await flushPromises();
        expect(w!.emitted('update:open')).toEqual([[false]]);
    });

    test('un addebito non riuscito lascia il pulsante acceso e «Annulla»', async () => {
        await apri();
        await compila();
        axiosPost.mockRejectedValueOnce({ response: { status: 500, data: {} } });
        registra().click();
        await flushPromises();
        expect(registra().disabled).toBe(false);
        expect(testoDi('annulla-spesa')).toBe('Annulla');
    });

    test('riaperta, la finestra riparte da capo', async () => {
        await apri();
        await compila();
        axiosPost.mockResolvedValueOnce({ data: { rate: [7], messaggio: 'Addebito registrato.' } });
        registra().click();
        await flushPromises();
        await w!.setProps({ open: false });
        await w!.setProps({ open: true });
        await flushPromises();
        expect(testoDi('annulla-spesa')).toBe('Annulla');
        await compila();
        expect(registra().disabled).toBe(false);
    });
});

describe('le voci lunghe si leggono intere', () => {
    test('il menu delle basi è largo quanto le sue voci, mai meno del campo', async () => {
        await apri();
        const menu = uno('base')!.querySelector('.v-select') as HTMLElement;
        menu.querySelector('.vs__search')!.dispatchEvent(new FocusEvent('focus'));
        await flushPromises();
        const elenco = corpo().querySelector<HTMLElement>('.vs__dropdown-menu')!;
        expect(elenco.style.width).toBe('max-content');
        expect(elenco.style.minWidth).not.toBe('');
        expect(elenco.style.maxWidth).toBe('calc(100vw - 2rem)');
    });

    test('la gestione sta su una riga sua, la voce sotto', async () => {
        await apri();
        expect(uno('gestione')!.parentElement!.className).not.toContain('grid-cols-2');
    });
});
