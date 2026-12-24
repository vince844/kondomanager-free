// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le carte di «Da decidere» dopo i ritocchi della tappa 5: il titolo con il badge e «Come funziona», la riga del caso, le scelte come schede con il radio nero
 * e la frase di ciò che fanno scritta con i nomi e le cifre veri; «Due importi» con la seconda cifra calcolata; «Emettile adesso» con il pulsante.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { reactive } from 'vue';

vi.mock('@inertiajs/vue3', async (originale) => {
    const vero = await originale<typeof import('@inertiajs/vue3')>();

    return { ...vero, Link: { props: ['href', 'prefetch'], template: '<a :href="href"><slot /></a>' }, router: { post: vi.fn(), get: vi.fn() }, usePage: () => ({ props: { flash: {}, errors: {} } }) };
});

const CarteDaDecidere = (await import('./CarteDaDecidere.vue')).default;
const MoneyInput = (await import('@/components/MoneyInput.vue')).default;
import { scelteIniziali, type Carta } from '@/lib/gestionale/esercizi/approvazione';

const INQUILINO: Carta = {
    chiave: 'inquilino', da_scegliere: true, gestione_id: 1, immobile_id: 3, anagrafica_id: 8, nome: 'Giuseppe Verdi', unita: 'Int. 3', parte: 9000, a_chi: ['Paola Galli'], proprietari: 'Paola Galli',
    scelta: null, importo_inquilino: null, nota: null, scelte: { proprietario_rimborsa: 'Rimborsa', inquilino: 'Al condominio', fra_loro: 'Non rimborsa', due_importi: 'Due importi' },
    frase: 'Giuseppe Verdi non ha rate.', titolo: 'Giuseppe Verdi, inquilino dell\'Int. 3, non ha rate a suo nome',
    caso: 'La sua parte del consuntivo è € 90,00. Nel 2025 le rate dell\'Int. 3 erano a nome di Paola Galli, la proprietaria. A chi le chiede il condominio?',
};
const RATE_MAI_EMESSE: Carta = {
    chiave: 'rate_mai_emesse', da_scegliere: true, scelta: null, importo: 300000, frase: 'x', titolo: 'Rate mai emesse, € 3.000,00', caso: 'Nel piano «Rate tetto 2025» la rata 2 non è mai stata emessa.',
    rate: [{ piano_rate_id: 4, piano: 'Rate tetto 2025', rata_id: 41, numero: 2, scadenza: '2025-07-01', importo: 300000, persone: 3, emetti_href: '/e', acconti_href: '/a' }],
};
const GESTIONE: Carta = { chiave: 'gestione', da_scegliere: true, gestione_id: 9, nome: 'Tetto 2025', importo: 324000, persone: 3, ordinaria: { id: 1, nome: 'Contabilità generale' }, possibili: ['ordinaria', 'sua'], scelta: null,
    frase: 'x', titolo: 'La gestione «Tetto 2025» non c\'è nel 2026', caso: 'Il suo conguaglio è € 3.240,00 per 3 persone. Dove va nel 2026?' };
const ACCORDO: Carta = { chiave: 'accordo', da_scegliere: true, accordo_id: 5, nome: 'Mario Bianchi', data_accordo: '2025-03-01', fino_al: '2026-03-01', importo: 60000, scelta: null, nota: 'Rate portate nel 2026 con la chiusura del 2025', frase: 'x', titolo: 'Mario Bianchi ha un accordo di rientro' };
const SALDO: Carta = { chiave: 'saldo', da_scegliere: true, saldo_id: 6, nome: 'Anna Bianchi', unita: 'Int. 2', importo: 5000, descrizione: null, scelta: null, frase: 'x', titolo: 'Un saldo scritto a mano per Anna Bianchi',
    conguaglio: 5000, differenza: 0, si_sostituisce: true, perche: null };

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });

function monta(carte: Carta[], scelte = reactive(scelteIniziali({}, carte))) {
    w = mount(CarteDaDecidere, {
        props: { carte, scelte, emissione: '/piani', riallineaFondi: '/riallinea', nuovo: '2026', vecchio: '2025', condominioId: 12 },
        attachTo: document.body,
        global: { stubs: { AccontiDaScalare: true, CampoGiorno: true, RifiutoEsercizioDaAprire: true, MoneyInput: { props: ['modelValue', 'moneyOptions'], template: '<input data-testid="campo" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />' } } },
    });

    return { w, scelte };
}
const scheda = (v: string) => w!.get(`[data-scelta="${v}"]`);

describe('l\'inquilino senza rate', () => {
    test('titolo con il badge e «Come funziona», e la riga del caso con le cifre', () => {
        monta([INQUILINO]);

        expect(w!.get('[data-testid="frase-della-carta"]').text()).toBe('Giuseppe Verdi, inquilino dell\'Int. 3, non ha rate a suo nome');
        expect(w!.get('[data-testid="badge-della-carta"]').text()).toBe('Da scegliere');
        expect(w!.get('[data-azione="come-funziona"]').text()).toBe('Come funziona');
        expect(w!.get('[data-testid="caso-della-carta"]').text()).toContain('La sua parte del consuntivo è € 90,00.');
    });

    test('ogni scheda ha la frase di ciò che fa, con i nomi veri e la cifra', () => {
        monta([INQUILINO]);

        expect(scheda('proprietario_rimborsa').text()).toContain('Il condominio chiede € 90,00 a Paola Galli. Giuseppe Verdi glieli rimborsa, fuori dal condominio.');
        expect(scheda('proprietario_rimborsa').text()).toContain('Il foglio di Paola Galli e il prospetto degli oneri accessori lo scrivono.');
        expect(scheda('inquilino').text()).toContain('Il condominio chiede € 90,00 a Giuseppe Verdi, con un saldo suo nel 2026.');
        expect(scheda('inquilino').text()).toContain('Paola Galli non c\'entra.');
        expect(scheda('fra_loro').text()).toContain('Il condominio chiede € 90,00 a Paola Galli, e Giuseppe Verdi non glieli rimborsa.');
        expect(scheda('fra_loro').text()).toContain('Il foglio di Paola Galli dice «regolati fra voi».');
        expect(scheda('due_importi').text()).toContain('Una parte la paga Giuseppe Verdi al condominio, il resto lo paga Paola Galli e se lo fa rimborsare.');
        expect(scheda('due_importi').text()).toContain('Scrivi la parte di Giuseppe Verdi: quella di Paola Galli si calcola.');
    });

    test('le schede sono radio neri; scegliere una scelta la accende e il badge diventa «Scelto»', async () => {
        const { scelte } = monta([INQUILINO]);
        const radio = w!.findAll('input[type="radio"]');

        expect(radio).toHaveLength(4);
        expect(radio.every((r) => r.classes().includes('accent-neutral-950'))).toBe(true);
        await scheda('inquilino').get('input').setValue(true);
        expect(scelte.inquilini['1|3|8'].scelta).toBe('inquilino');
        expect(scheda('inquilino').attributes('data-attiva')).toBe('si');
        expect(w!.get('[data-testid="badge-della-carta"]').text()).toBe('Scelto');
    });

    test('«Due importi» ha due campi: la parte dell\'inquilino si scrive, quella del proprietario si calcola e non si scrive', async () => {
        const { scelte } = monta([INQUILINO]);
        expect(w!.find('[data-testid="due-importi"]').exists()).toBe(false);
        await scheda('due_importi').get('input').setValue(true);

        const due = w!.get('[data-testid="due-importi"]');
        expect(due.text()).toContain('A Giuseppe Verdi, dal condominio');
        expect(due.text()).toContain('A Paola Galli, che se lo fa rimborsare');
        expect(due.get('[data-testid="importo-del-proprietario"]').text()).toBe('—');
        expect(w!.get('[data-testid="badge-della-carta"]').text()).toBe('Da scegliere');

        await due.get('[data-testid="importo-dell-inquilino"]').setValue('50,00');
        expect(scelte.inquilini['1|3|8'].importo).toBe('50,00');
        expect(due.get('[data-testid="importo-del-proprietario"]').text()).toBe('€ 40,00 = € 90,00 − € 50,00');
        expect(w!.findAll('[data-testid="importo-del-proprietario"] input')).toHaveLength(0);
        expect(w!.get('[data-testid="badge-della-carta"]').text()).toBe('Scelto');
    });

    test('una gestione con una strada sola ha la scheda già scelta; senza strade c\'è solo la frase', async () => {
        monta([{ ...GESTIONE, da_scegliere: false, ordinaria: null, possibili: ['sua'], scelta: 'sua', caso: 'Il 2027 non ha una gestione ordinaria: resta su una gestione sua.' } as Carta]);
        const radio = w!.findAll('input[type="radio"]');
        expect(radio).toHaveLength(1);
        expect((radio[0].element as HTMLInputElement).checked).toBe(true);
        expect(w!.text()).toContain('Il 2027 non ha una gestione ordinaria');
        w!.unmount();

        monta([{ ...GESTIONE, ordinaria: null, possibili: [], caso: 'Crea prima la gestione ordinaria del 2027.' } as Carta]);
        expect(w!.findAll('input[type="radio"]')).toHaveLength(0);
        expect(w!.text()).toContain('Crea prima la gestione ordinaria del 2027.');
        expect(w!.get('[data-testid="badge-della-carta"]').text()).toBe('Da scegliere');
    });

    test('con una cifra più della sua parte la seconda non si calcola', async () => {
        monta([INQUILINO]);
        await scheda('due_importi').get('input').setValue(true);
        expect(w!.find('[data-testid="errore-importo"]').exists()).toBe(false);
        await w!.get('[data-testid="importo-dell-inquilino"]').setValue('120,00');

        expect(w!.get('[data-testid="importo-del-proprietario"]').text()).toBe('—');
        expect(w!.get('[data-testid="errore-importo"]').text()).toBe('Da € 0,00 a € 90,00, la sua parte.');
        expect(w!.get('[data-testid="badge-della-carta"]').text()).toBe('Da scegliere');
    });

    test('su un credito i due campi dicono in quale saldo va, e la seconda cifra si calcola senza il meno (Coda 1220)', async () => {
        monta([{ ...INQUILINO, parte: -7352 }]);
        await scheda('due_importi').get('input').setValue(true);
        const due = w!.get('[data-testid="due-importi"]');
        await due.get('[data-testid="importo-dell-inquilino"]').setValue('20,00');

        expect(due.text()).toContain('Nel saldo di Giuseppe Verdi');
        expect(due.text()).toContain('Nel saldo di Paola Galli, ma spetta a Giuseppe Verdi');
        expect(due.text()).not.toContain('rimborsare');
        expect(due.get('[data-testid="importo-del-proprietario"]').text()).toBe('€ 53,52 = € 73,52 − € 20,00');
        expect(w!.get('[data-testid="badge-della-carta"]').text()).toBe('Scelto');

        await due.get('[data-testid="importo-dell-inquilino"]').setValue('73,53');
        expect(w!.get('[data-testid="errore-importo"]').text()).toBe('Da € 0,00 a € 73,52, il suo credito.');
        expect(w!.get('[data-testid="badge-della-carta"]').text()).toBe('Da scegliere');
    });

    test('il campo riceve le opzioni con la virgola dei decimali: scrive «50,00», non «0.00»', async () => {
        // Il campo vero, con le stesse opzioni che la carta gli dà, scrive la cifra con la virgola e il punto delle migliaia.
        const opzioni = { prefix: '', suffix: '', thousands: '.', decimal: ',', precision: 2, allowBlank: true, masked: true, disableNegative: true };
        const vero = mount(MoneyInput, { props: { modelValue: '50,00', moneyOptions: opzioni } });
        expect((vero.element as HTMLInputElement).value).toBe('50,00');
        vero.unmount();
        // Senza le opzioni il campo scrive il punto dei decimali: è il «0.00» che si vedeva (il difetto è nelle opzioni di partenza di `MoneyInput`, non nella pagina).
        const senza = mount(MoneyInput, { props: { modelValue: '50,00' } });
        expect((senza.element as HTMLInputElement).value).not.toBe('50,00');
        senza.unmount();
        const lungo = mount(MoneyInput, { props: { modelValue: '1.250,50', moneyOptions: opzioni } });
        expect((lungo.element as HTMLInputElement).value).toBe('1.250,50');
        lungo.unmount();
    });
});

describe('le altre carte', () => {
    test('rate mai emesse: «Nel conguaglio» è una scheda con il radio e la frase; «Emettile adesso» una scheda con il pulsante «Emetti le rate…»', () => {
        monta([RATE_MAI_EMESSE]);

        expect(w!.get('[data-testid="frase-della-carta"]').text()).toBe('Rate mai emesse, € 3.000,00');
        expect(scheda('nel_conguaglio').text()).toContain('I € 3.000,00 vanno nei saldi del 2026, persona per persona. La rata 2 del 2025 risulta «portata nel 2026» e non si emette più.');
        expect(scheda('nel_conguaglio').find('input[type="radio"]').exists()).toBe(true);
        expect(scheda('emettile_adesso').find('input').exists()).toBe(false);
        expect(scheda('emettile_adesso').text()).toContain('Emetti la rata nel 2026, alla data che scegli. Tiene la sua scadenza del 2025, diventa una rata da pagare, e la ritrovi al passo «Rate non pagate».');
        expect(scheda('emettile_adesso').get('[data-azione="emetti-adesso"]').text()).toBe('Emetti le rate…');
    });

    test('rate mai emesse di più piani: le frasi dicono «le rate 2 e 3»', () => {
        monta([{ ...RATE_MAI_EMESSE, rate: [...(RATE_MAI_EMESSE as any).rate, { ...(RATE_MAI_EMESSE as any).rate[0], rata_id: 42, numero: 3, piano_rate_id: 5 }] } as Carta]);

        expect(scheda('nel_conguaglio').text()).toContain('Le rate 2 e 3 del 2025');
        expect(scheda('emettile_adesso').text()).toContain('Emetti le rate nel 2026, alla data che scegli. Tengono le loro scadenze del 2025, diventano rate da pagare');
    });

    test('il pulsante chiede alla pagina di aprire la finestra delle rate, con le rate della carta', async () => {
        monta([RATE_MAI_EMESSE]);
        await w!.get('[data-azione="emetti-adesso"]').trigger('click');

        expect(w!.emitted('emetti')![0]).toEqual([(RATE_MAI_EMESSE as any).rate]);
    });

    test('la gestione finita: due schede con la frase e il nome della gestione', () => {
        monta([GESTIONE]);

        expect(w!.get('[data-testid="frase-della-carta"]').text()).toBe('La gestione «Tetto 2025» non c\'è nel 2026');
        expect(scheda('ordinaria').text()).toContain('Sull\'ordinaria «Contabilità generale»');
        expect(scheda('ordinaria').text()).toContain('Si somma ai saldi dell\'ordinaria: ognuno ha un saldo solo, chiesto con le rate dell\'ordinaria.');
        expect(scheda('sua').text()).toContain('«Tetto 2025» continua nel 2026, con i suoi saldi. Li chiedi con un piano rate suo.');
    });

    test('l\'accordo di rientro e il saldo scritto a mano hanno le loro frasi', () => {
        monta([ACCORDO, SALDO]);

        expect(w!.get('[data-carta="accordo"] [data-scelta="restano"]').text()).toContain('Le rate restano con le date concordate, e il saldo del 2026 non le conta.');
        // Le date dell'accordo una volta sola, nel caso in testa: niente seconda riga che le ripete.
        expect(w!.get('[data-carta="accordo"]').text()).not.toContain('L\'accordo va dal');
        expect(w!.get('[data-carta="accordo"] [data-scelta="nel_saldo"]').text()).toContain('l\'accordo si chiude con la nota «Rate portate nel 2026 con la chiusura del 2025»');
        expect(w!.get('[data-carta="saldo"] [data-scelta="tieni"]').text()).toContain('il riporto si aggiunge come riga in più: la persona ha due righe.');
        // Il conguaglio passato agli eredi con la successione non va a chi ha il saldo: le due righe non sono della stessa persona.
        monta([{ ...SALDO, agli_eredi: true } as Carta]);
        expect(w!.get('[data-carta="saldo"] [data-scelta="tieni"]').text()).toContain('il conguaglio va anche agli eredi: le due cifre si sommano.');
        expect(w!.get('[data-carta="saldo"] [data-scelta="sostituisci"]').text()).toContain('Il saldo scritto si toglie, e resta il riporto.');
    });

    test('il saldo scritto a mano che è già il conguaglio (Coda 1227): la differenza, e «Sostituiscilo» spento con il perché', async () => {
        const { scelte } = monta([SALDO]);
        expect(w!.findAll('[data-carta="saldo"] [data-scelta]').map((x) => x.attributes('data-scelta'))).toEqual(['gia', 'tieni', 'sostituisci']);
        expect(scheda('gia').text()).toContain('Resta, e del conguaglio non si aggiunge niente: le due cifre sono uguali.');
        expect(scheda('tieni').get('[data-testid="nota-della-scelta"]').text()).toBe('Se è un\'altra cosa: un acconto, o un debito di prima.');
        await scheda('gia').get('input').setValue(true);
        expect(scelte.saldi[6]).toBe('gia');

        w!.unmount();
        monta([{ ...SALDO, importo: 10000, conguaglio: 9803, differenza: -197, si_sostituisce: false, perche: 'è già in un piano rate' } as Carta]);
        expect(scheda('gia').text()).toContain('Resta, e del conguaglio si aggiunge solo la differenza: − € 1,97.');
        expect(scheda('sostituisci').text()).toContain('Non si può: è già in un piano rate.');
        expect(scheda('sostituisci').get('input').attributes('disabled')).toBeDefined();
        expect(scheda('gia').get('input').attributes('disabled')).toBeUndefined();
    });

    test('il saldo scritto per tutta l\'unità (Coda 1257): le frasi delle scelte sono quelle con la parte di ognuno', () => {
        monta([{ ...SALDO, nome: 'tutta l\'unità Int. 1', importo: 10000, conguaglio: 9803, differenza: -197,
            frase_gia: 'Resta, e del conguaglio si aggiunge solo la differenza: Ada − € 0,98 e Dario − € 0,99.',
            frase_tieni: 'Resta per tutta l\'unità, e il riporto si aggiunge a nome di ognuno: le due cifre si sommano.' } as Carta]);
        expect(scheda('gia').text()).toContain('Ada − € 0,98 e Dario − € 0,99.');
        expect(scheda('tieni').text()).toContain('Resta per tutta l\'unità, e il riporto si aggiunge a nome di ognuno');
        expect(scheda('tieni').text()).not.toContain('la persona ha due righe');
    });

    test('da due saldi a mano «È già il conguaglio per tutti» sceglie per tutti, dalla prima carta', async () => {
        const { scelte } = monta([SALDO, ACCORDO, { ...SALDO, saldo_id: 7, nome: 'Rossi' } as Carta]);
        expect(w!.findAll('[data-testid="saldi-per-tutti"]')).toHaveLength(1);
        await w!.get('[data-azione="tutti-gia-conguaglio"]').trigger('click');
        expect(scelte.saldi).toEqual({ 6: 'gia', 7: 'gia' });

        w!.unmount();
        monta([SALDO]);
        expect(w!.find('[data-testid="saldi-per-tutti"]').exists()).toBe(false);
    });

    test('«Come funziona» dice la sezione della carta', async () => {
        monta([ACCORDO, SALDO]);
        const bottoni = w!.findAll('[data-azione="come-funziona"]');
        await bottoni[0].trigger('click');
        await bottoni[1].trigger('click');

        expect(w!.emitted('guida')).toEqual([['accordo'], ['saldo']]);
    });
});

const ACCONTO_BIANCHI = { gestione_id: 7, anagrafica_id: 21, nome: 'Mario Bianchi', gestione: 'Facciata', importo: 15000, senza_quote: true, nel_rendiconto: false, scelta: null, frase: '€ 150,00 nella gestione Facciata, versato il 10/12/2026.' };
const ACCONTO_VERDI = { ...ACCONTO_BIANCHI, anagrafica_id: 22, nome: 'Anna Verdi', importo: 4000, frase: '€ 40,00 nella gestione Facciata, versato il 11/12/2026.' };
const accontiCarta = (persone: typeof ACCONTO_BIANCHI[], ordinaria: { id: number; nome: string } | null = { id: 1, nome: 'Ordinaria 2027' }): Carta => ({
    chiave: 'acconti', da_scegliere: true, titolo: 'Acconti dove non ci sono quote', caso: 'Scegli che cosa diventa nel 2027.', frase: 'x',
    nel_conguaglio: 'entra nei saldi del 2027 a credito.', resta_un_acconto: 'passa all\'ordinaria del 2027 come acconto, e la prossima emissione propone di scalarlo.', ordinaria, persone: persone as never,
});

describe('gli acconti dove non ci sono quote (Coda 1078)', () => {
    test('una riga sola: le due scelte spiegate, due radio, nessun «Tutti» e «Avanti» aspetta la scelta (badge «Da scegliere»)', () => {
        monta([accontiCarta([ACCONTO_BIANCHI])]);

        expect(w!.get('[data-testid="frase-della-carta"]').text()).toBe('Acconti dove non ci sono quote');
        expect(w!.get('[data-testid="acconti-le-due-scelte"]').text()).toContain('Nel conguaglio');
        expect(w!.get('[data-testid="acconti-le-due-scelte"]').text()).toContain('Resta un acconto');
        expect(w!.get('[data-testid="acconti-le-due-scelte"]').text()).toContain('passa all\'ordinaria del 2027 come acconto');
        expect(w!.find('[data-testid="acconti-per-tutti"]').exists()).toBe(false);
        expect(w!.findAll('[data-acconto] input[type="radio"]')).toHaveLength(2);
        expect(w!.get('[data-testid="badge-della-carta"]').text()).toBe('Da scegliere');
        expect(w!.get('[data-testid="badge-dell-acconto"]').text()).toBe('Da scegliere');
        expect(w!.get('[data-testid="frase-dell-acconto"]').text()).toContain('€ 150,00 nella gestione Facciata');
    });

    test('scegliere una riga la segna «Scelto» e scrive la scelta con la chiave «gestione|persona»', async () => {
        const { scelte } = monta([accontiCarta([ACCONTO_BIANCHI])]);
        await w!.get('[data-acconto="7|21"] input[value="conguaglio"]').setValue(true);

        expect(scelte.acconti['7|21']).toBe('conguaglio');
        expect(w!.get('[data-testid="badge-dell-acconto"]').text()).toBe('Scelto');
        expect(w!.get('[data-testid="badge-della-carta"]').text()).toBe('Scelto');
    });

    test('da due righe «Tutti nel conguaglio» e «Tutti come acconto» scelgono per tutte; la carta è «Scelto» solo con tutte', async () => {
        const { scelte } = monta([accontiCarta([ACCONTO_BIANCHI, ACCONTO_VERDI])]);
        await w!.get('[data-acconto="7|21"] input[value="acconto"]').setValue(true);

        expect(w!.get('[data-testid="badge-della-carta"]').text()).toBe('Da scegliere');
        await w!.get('[data-azione="tutti-nel-conguaglio"]').trigger('click');
        expect(scelte.acconti).toEqual({ '7|21': 'conguaglio', '7|22': 'conguaglio' });
        expect(w!.get('[data-testid="badge-della-carta"]').text()).toBe('Scelto');
        await w!.get('[data-azione="tutti-come-acconto"]').trigger('click');
        expect(scelte.acconti).toEqual({ '7|21': 'acconto', '7|22': 'acconto' });
    });

    test('senza un\'ordinaria nel nuovo anno «Resta un acconto» è spento, anche per tutti', () => {
        monta([accontiCarta([ACCONTO_BIANCHI, ACCONTO_VERDI], null)]);

        expect(w!.get('[data-acconto="7|21"] input[value="acconto"]').attributes('disabled')).toBeDefined();
        expect(w!.get('[data-azione="tutti-come-acconto"]').attributes('disabled')).toBeDefined();
    });

    test('sotto i 640 px i radio vanno sotto il nome (colonna), da 640 px a fianco; il tema scuro ha le sue classi', () => {
        monta([accontiCarta([ACCONTO_BIANCHI])]);
        const riga = w!.get('[data-acconto="7|21"]');

        expect(riga.classes()).toContain('flex-col');
        expect(riga.classes()).toContain('sm:flex-row');
        expect(riga.html()).toContain('dark:accent-white');
        expect(w!.get('[data-testid="acconti-persone"]').classes().join(' ')).toContain('dark:border-border');
    });

    test('«Come funziona» dice la sezione «acconti»', async () => {
        monta([accontiCarta([ACCONTO_BIANCHI])]);
        await w!.get('[data-azione="come-funziona"]').trigger('click');

        expect(w!.emitted('guida')).toEqual([['acconti']]);
    });
});
