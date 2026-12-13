// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Manda la stampa del riporto»: la finestra parte dall'oggetto e dal testo del programma, dice quante persone ha ogni scelta e, finché un saldo del riporto non è
 * in un piano, che il foglio dirà «con le rate del 2027». L'anteprima porta le scelte, mostra il messaggio della prima persona, chi non ha un indirizzo con il suo
 * foglio da scaricare e il tetto. L'invio porta le persone viste e rimaste e tutte quelle dell'anteprima; dopo, il pulsante si spegne e «Invia le altre» manda chi
 * resta. Una risposta che non arriva non dice «non sono partite». Cambiare una scelta toglie l'anteprima.
 */
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import vSelect from 'vue-select';

const axiosGet = vi.fn();
const axiosPost = vi.fn();
vi.mock('axios', () => ({ default: { get: (...a: unknown[]) => axiosGet(...a), post: (...a: unknown[]) => axiosPost(...a) } }));
const routerReload = vi.fn();
vi.mock('@inertiajs/vue3', () => ({ router: { reload: (...a: unknown[]) => routerReload(...a) } }));

const InvioDellaStampaDelRiporto = (await import('./InvioDellaStampaDelRiporto.vue')).default;
const { FRASE_ESITO_INCERTO } = await import('@/lib/gestionale/rendiconto/invioDeiFogli');

const INDIRIZZI = { opzioni: '/riporto/opzioni', anteprima: '/riporto/anteprima', invia: '/riporto/invia', pdf: '/riporto/pdf' };
const opzioni = (extra: Record<string, unknown> = {}) => ({
    oggetto: '[condominio]: che cosa passa dal [esercizio] al nuovo esercizio', oggetto_di_serie: '[condominio]: che cosa passa dal [esercizio] al nuovo esercizio',
    testo_di_serie: 'Le mando in PDF che cosa passa dal [esercizio] al nuovo esercizio.', indirizzi: ['email', 'email_secondaria'], campi: {},
    conteggi: { con_riporto: 6, tutte: 8, a_debito: 5, a_credito: 1, con_email: 7 }, saldi_senza_piano: 2, quando_senza_piano: 'con le rate del 2027',
    senza_server_posta: false, tetto_messaggi: 50, tetto_fogli: 200, ...extra,
});
const persona = (id: number, nome: string, extra: Record<string, unknown> = {}) => ({
    id, nome, indirizzi: [{ tipo: 'email', indirizzo: `${nome.toLowerCase()}@prova.it` }], senza_email: false, solo_pec: false, ultimo: null, ...extra,
});
const anteprima = (extra: Record<string, unknown> = {}) => ({
    persone: [persona(2, 'Bianchi'), persona(1, 'Neri', { indirizzi: [{ tipo: 'email', indirizzo: 'neri@prova.it' }, { tipo: 'email_secondaria', indirizzo: 'neri.casa@prova.it' }] }),
        persona(4, 'Verdi', { indirizzi: [], senza_email: true })],
    messaggi: 3, senza_indirizzo: ['Verdi'], partono: { persone: 2, messaggi: 3 }, tetto_messaggi: 50, tetto_fogli: 200,
    conteggi: { con_riporto: 6, tutte: 8, a_debito: 5, a_credito: 1, con_email: 7 },
    esempio: { persona: 'Bianchi', oggetto: 'Via Verdi: che cosa passa dal 2026 al nuovo esercizio', saluto: 'Gentile Bianchi,', righe: ['Le mando in PDF che cosa passa dal 2026.',
        'Il foglio in allegato è stato preparato il 12/12/2026 alle 11:00: la rata e la scadenza, se ci sono, sono quelle di quel giorno.'], chiusura: 'Cordiali saluti, Via Verdi' },
    senza_server_posta: false, ...extra,
});
const riepilogo = { persone: 2, messaggi: 3, inviate: 0, in_coda: 3, non_partite: 0, errori: [], senza_indirizzo: ['Verdi'], restanti: null, aggiunte: 0, uscite: 0 };

let w: VueWrapper | null = null;
const el = (id: string) => document.body.querySelector(`[data-testid="${id}"]`) as HTMLElement | null;
const testo = () => (document.body.textContent ?? '').replace(/\s+/g, ' ');
const menu = () => w!.findAllComponents(vSelect)[0];

async function apri(o = opzioni()) {
    axiosGet.mockResolvedValueOnce({ data: o });
    w = mount(InvioDellaStampaDelRiporto, { attachTo: document.body, props: { indirizzi: INDIRIZZI } });
    void (w.vm as any).apri();
    await flushPromises();
}
async function conAnteprima(dati = anteprima()) {
    await apri();
    axiosPost.mockResolvedValueOnce({ data: dati });
    el('anteprima')!.click();
    await flushPromises();
}

beforeEach(() => {
    axiosGet.mockReset();
    axiosPost.mockReset();
});
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('la finestra', () => {
    test('parte dall\'oggetto e dal testo del programma e dagli ultimi indirizzi; il menu dice quante persone ha ogni scelta', async () => {
        await apri();

        expect(axiosGet).toHaveBeenCalledWith('/riporto/opzioni');
        expect((el('oggetto') as HTMLInputElement).value).toBe('[condominio]: che cosa passa dal [esercizio] al nuovo esercizio');
        expect((el('testo') as HTMLTextAreaElement).value).toBe('Le mando in PDF che cosa passa dal [esercizio] al nuovo esercizio.');
        expect(menu().props('modelValue')).toBe('con_riporto');
        expect((menu().props('options') as Array<{ nome: string }>).map((o) => o.nome)).toEqual([
            'Chi ha qualcosa che passa (6)', 'Tutti i condòmini (8)', 'Chi è a debito (5)', 'Chi è a credito (1)', 'Chi ha un indirizzo (7)',
        ]);
        expect(el('aiuto-della-scelta')!.textContent).toContain('qualcosa che passa');
        expect(el('frase-fissa')!.textContent).toContain('il giorno e l\'ora in cui il foglio è stato preparato');
        expect(document.body.querySelector('[data-indirizzo="pec"] [role="checkbox"]')!.getAttribute('aria-checked')).toBe('false');
        expect(document.body.querySelector('[data-indirizzo="email"] [role="checkbox"]')!.getAttribute('aria-checked')).toBe('true');
        expect(el('avviso-pec')).toBeNull();
        // Fuori dal modello delle altre finestre: nessun modello dello studio, nessun <select> del browser.
        expect(document.body.querySelector('select')).toBeNull();
        expect(el('anteprima-persone')).toBeNull();
    });

    test('con saldi non ancora in un piano la finestra dice che il foglio non ha la rata; senza, non lo dice', async () => {
        await apri();
        expect(el('saldi-senza-piano')!.textContent).toContain('Il foglio dirà «con le rate del 2027». Se prima rendi incassabili i saldi, dirà la rata e la scadenza.');
        w!.unmount();
        document.body.innerHTML = '';
        await apri(opzioni({ saldi_senza_piano: 0 }));
        expect(el('saldi-senza-piano')).toBeNull();
    });

    test('senza un server di posta lo dice in testa, e si può scaricare lo stesso', async () => {
        await apri(opzioni({ senza_server_posta: true }));
        expect(el('senza-server')!.textContent).toContain('Nessun server di posta configurato');
        expect(el('scarica-il-pdf')!.getAttribute('href')).toBe('/riporto/pdf?chi=con_riporto');
    });

    test('le opzioni che non si caricano: la frase dell\'errore, e niente da inviare', async () => {
        axiosGet.mockRejectedValueOnce({ response: { status: 422, data: { message: 'La stampa del riporto si manda dopo «Riporta il conguaglio».' } } });
        w = mount(InvioDellaStampaDelRiporto, { attachTo: document.body, props: { indirizzi: INDIRIZZI } });
        void (w.vm as any).apri();
        await flushPromises();

        expect(el('errore')!.textContent).toContain('Riporta il conguaglio');
        expect(el('invia')).toBeNull();
        expect(el('scarica-il-pdf')).toBeNull();
    });

    test('la PEC si spunta con la sua avvertenza, e cambiare gli indirizzi o chi riceve toglie l\'anteprima', async () => {
        await conAnteprima();
        expect(el('anteprima-persone')).not.toBeNull();
        (document.body.querySelector('[data-indirizzo="pec"] [role="checkbox"]') as HTMLElement).click();
        await flushPromises();
        expect(el('avviso-pec')!.textContent).toContain('non come PEC');
        expect(el('anteprima-persone')).toBeNull();

        axiosPost.mockResolvedValueOnce({ data: anteprima() });
        el('anteprima')!.click();
        await flushPromises();
        menu().vm.$emit('update:modelValue', 'a_debito');
        await flushPromises();
        expect(el('anteprima-persone')).toBeNull();
        expect(el('aiuto-della-scelta')!.textContent).toContain('Chi deve in tutto');
        expect(el('scarica-il-pdf')!.getAttribute('href')).toBe('/riporto/pdf?chi=a_debito');
    });
});

describe('l\'anteprima', () => {
    test('porta le scelte, mostra il messaggio della prima persona, chi non ha un indirizzo con il suo foglio da scaricare, e quanti partono', async () => {

        await conAnteprima();

        const [rotta, corpo] = axiosPost.mock.calls.at(-1) as [string, Record<string, any>];
        expect(rotta).toBe('/riporto/anteprima');
        expect(corpo).toEqual({ chi: 'con_riporto', indirizzi: ['email', 'email_secondaria'], oggetto: '[condominio]: che cosa passa dal [esercizio] al nuovo esercizio',
            testo: 'Le mando in PDF che cosa passa dal [esercizio] al nuovo esercizio.' });
        expect(el('conteggi')!.textContent).toBe('3 email a 2 persone.');
        expect(el('riepilogo')!.textContent).toBe('3 email a 2 persone.');
        expect(el('esempio')!.textContent).toContain('Gentile Bianchi,');
        expect(el('esempio')!.textContent).toContain('In allegato la pagina di Bianchi, in PDF.');
        expect(el('senza-indirizzo-riquadro')!.textContent).toContain('Senza un indirizzo fra quelli scelti: Verdi.');
        expect((document.body.querySelector('[data-testid="senza-indirizzo"] a') as HTMLAnchorElement).getAttribute('href')).toBe('/riporto/pdf?persone[]=4');
        expect(document.body.querySelectorAll('[data-testid="persona-anteprima"]')).toHaveLength(3);
        expect(el('tetto')).toBeNull();
        expect(el('invia')!.textContent).toContain('Invia 3 email');
    });

    test('il tetto lo dice prima, sulle persone intere, con «Invia le altre» per il resto', async () => {
        await conAnteprima(anteprima({ messaggi: 3, partono: { persone: 1, messaggi: 1 }, tetto_messaggi: 1, persone: [persona(2, 'Bianchi'), persona(1, 'Neri')], senza_indirizzo: [] }));
        expect(el('tetto')!.textContent).toContain('Con questo clic partono 1 email a 1 persona');
        expect(el('tetto')!.textContent).toContain('Invia le altre');
        expect(el('invia')!.textContent).toContain('Invia 1 email');
    });

    test('accanto alla persona l\'ultimo invio, senza dire «consegnata»', async () => {
        await conAnteprima(anteprima({ persone: [persona(2, 'Bianchi', { ultimo: { quando: '2026-12-12 11:00', stato: 'inviato', righe: [] } }),
            persona(1, 'Neri', { ultimo: { quando: '2026-12-12 11:05', stato: 'non_partito', righe: [{ id: 3, destinatario: 'neri@prova.it', tipo: 'email', stato: 'non_partita', quando: '2026-12-12 11:05', errore: 'Il server non conosce l\'indirizzo.' }] } })],
        senza_indirizzo: [] }));
        const righe = [...document.body.querySelectorAll('[data-testid="ultimo-invio"]')].map((e) => e.textContent);

        expect(righe).toEqual(['Stampa inviata il 12/12/2026 alle 11:00, consegna non provata.', 'Stampa non partita il 12/12/2026 alle 11:05: il server non conosce l\'indirizzo.']);
    });

    test('una scelta vuota lo dice, e «Invia» non c\'è da spingere', async () => {
        await conAnteprima(anteprima({ persone: [], messaggi: 0, senza_indirizzo: [], partono: { persone: 0, messaggi: 0 }, esempio: null }));
        expect(el('nessuna-persona')!.textContent).toBe('Nessuna persona in questa scelta.');
        expect((el('invia') as HTMLButtonElement).disabled).toBe(true);
    });

    test('un\'anteprima che arriva dopo un cambio delle scelte si scarta', async () => {
        await apri();
        let risolvi!: (v: unknown) => void;
        axiosPost.mockReturnValueOnce(new Promise((r) => { risolvi = r; }));
        el('anteprima')!.click();
        await flushPromises();
        menu().vm.$emit('update:modelValue', 'tutte');
        risolvi({ data: anteprima() });
        await flushPromises();

        expect(el('anteprima-persone')).toBeNull();
    });
});

describe('l\'invio', () => {
    test('porta le persone viste e rimaste e tutte quelle dell\'anteprima; poi il pulsante si spegne e l\'esito si legge', async () => {
        await conAnteprima();
        (document.body.querySelector('[aria-label="Togli Bianchi"]') as HTMLElement).click();
        await flushPromises();
        expect(el('invia')!.textContent).toContain('Invia 2 email');
        axiosPost.mockResolvedValueOnce({ data: riepilogo });
        el('invia')!.click();
        await flushPromises();

        const [rotta, corpo] = axiosPost.mock.calls.at(-1) as [string, Record<string, any>];
        expect(rotta).toBe('/riporto/invia');
        expect(corpo.viste).toEqual([1]);
        expect(corpo.in_anteprima).toEqual([2, 1, 4]);
        expect(corpo.chi).toBe('con_riporto');
        expect((el('invia') as HTMLButtonElement).disabled).toBe(true);
        expect(testo()).toContain('Email in coda 3.');
        expect(testo()).toContain('Senza un indirizzo fra quelli scelti: Verdi. Scarica il loro foglio.');
        expect(testo()).toContain('Fatto. Per un altro invio rifai l\'anteprima.');
        // La strada si rilegge, perché «Annulla l'approvazione» dica a chi è partita.
        expect(routerReload).toHaveBeenCalledWith(expect.objectContaining({ only: ['strada_chiusura'] }));
    });

    test('chi resta oltre il tetto parte con «Invia le altre»', async () => {
        await conAnteprima();
        axiosPost.mockResolvedValueOnce({ data: { ...riepilogo, restanti: { persone: [7, 8], messaggi: 2 } } });
        el('invia')!.click();
        await flushPromises();
        expect(testo()).toContain('Restano 2 persone: premi «Invia le altre».');

        axiosPost.mockResolvedValueOnce({ data: { ...riepilogo, restanti: null } });
        el('invia-le-altre')!.click();
        await flushPromises();
        expect((axiosPost.mock.calls.at(-1) as [string, Record<string, any>])[1].viste).toEqual([7, 8]);
        expect(el('invia-le-altre')).toBeNull();
    });

    test('un invio senza risposta, o con un errore del server, dice di guardare prima di riprovare; un rifiuto del programma dice il suo perché', async () => {
        for (const errore of [new Error('Network Error'), { response: { status: 500, data: { message: 'Server Error' } } }]) {
            await conAnteprima();
            axiosPost.mockRejectedValueOnce(errore);
            el('invia')!.click();
            await flushPromises();
            expect(el('errore')!.textContent).toBe(FRASE_ESITO_INCERTO);
            expect((el('invia') as HTMLButtonElement).disabled).toBe(false);
            w!.unmount();
            document.body.innerHTML = '';
        }
        await conAnteprima();
        axiosPost.mockRejectedValueOnce({ response: { status: 422, data: { message: 'Nessuna persona fra quelle scelte ha un indirizzo fra quelli spuntati: non parte niente.' } } });
        el('invia')!.click();
        await flushPromises();
        expect(el('errore')!.textContent).toContain('non parte niente');
    });
});
