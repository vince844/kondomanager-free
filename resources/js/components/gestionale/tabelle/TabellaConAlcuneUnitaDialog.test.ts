// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra «Una tabella con alcune unità» (Coda 1016, decisioni 1275 e 1276). Il caso: Via Roma 12, il tetto dei box A e C, € 300,00; Box A 12.50
 * millesimi, Box C 17.50: pagano € 125,00 e € 175,00; in parti uguali € 150,00 e € 150,00.
 *
 * Si prova: le scorciatoie (e che quelle senza unità non ci sono), il nome che segue le unità finché non si scrive a mano, l'anteprima «Quanto paga
 * ognuno» (sull'importo della voce, o su € 100,00), l'avviso delle parti uguali, «Riporta a 1000», l'unità senza millesimi detta a parole, la tabella che
 * c'è già (con «Usa» come pulsante principale e «Crea lo stesso»), le due strade («Crea e usa» con una chiamata JSON che non cambia pagina, «Crea» dalla
 * pagina «Tabelle» che lascia fare al server) e la forma della finestra per uno schermo da portatile.
 *
 * Che cosa non copre: lo schermo vero a 1280 × 720 (jsdom non fa il layout: la prova guarda le classi, la prova a video guarda lo schermo); i valori
 * scritti dal server, che prova `TabellaConAlcuneUnitaTest`.
 */
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const chiamate = vi.hoisted(() => ({
    get: [] as string[],
    post: [] as { url: string; dati: Record<string, unknown> }[],
    router: [] as { url: string; dati: Record<string, unknown> }[],
    visite: [] as string[],
    esistente: null as { id: number; nome: string } | null,
    rifiuto: null as null | { status: number; data: unknown },
    guastoDati: false,
    guastoControllo: false,
    /** La creazione resta in corso finché `sblocca` non viene chiamata. */
    trattieni: false,
    sblocca: null as null | (() => void),
    /** La rete cade: nessuna risposta del server. */
    reteCaduta: false,
}));

vi.mock('axios', () => ({
    default: {
        get: vi.fn(async (url: string) => { chiamate.get.push(url); if (chiamate.guastoDati) throw new Error('rete'); return { data: DATI }; }),
        post: vi.fn(async (url: string, dati: Record<string, unknown>) => {
            chiamate.post.push({ url, dati });
            if (chiamate.guastoControllo && url.includes('controlla')) throw new Error('rete');
            if (url.includes('controlla')) return { data: { esistente: chiamate.esistente } };
            if (chiamate.trattieni) await new Promise<void>((ok) => { chiamate.sblocca = ok; });
            if (chiamate.reteCaduta) throw new Error('Network Error');
            if (chiamate.rifiuto) throw { response: chiamate.rifiuto };
            return { data: { id: 55, nome: dati.nome } };
        }),
    },
}));
vi.mock('@inertiajs/vue3', () => ({
    router: {
        post: vi.fn((url: string, dati: Record<string, unknown>) => { chiamate.router.push({ url, dati }); }),
        visit: vi.fn((url: string) => { chiamate.visite.push(url); }),
    },
}));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (n: string) => n }) }));
vi.mock('vue-select', () => ({
    default: {
        name: 'VSelectFinto',
        props: ['options', 'modelValue', 'label', 'reduce', 'clearable', 'searchable', 'inputId'],
        emits: ['update:modelValue'],
        template: '<div class="v-select-finto" />',
    },
}));
(globalThis as unknown as { route: unknown }).route = (nome: string, p: Record<string, number> = {}) => `/${nome}/${p.condominio}${p.tabella ? '/' + p.tabella : ''}`;

const DATI = {
    unita: [
        { id: 1, nome: 'Interno 1', palazzina: null, scala: { id: 1, nome: 'Scala A' }, proprietari: ['Rossi Mario'] },
        { id: 2, nome: 'Interno 2', palazzina: null, scala: { id: 1, nome: 'Scala A' }, proprietari: ['Bianchi Anna'] },
        { id: 3, nome: 'Interno 3', palazzina: null, scala: { id: 2, nome: 'Scala B' }, proprietari: ['Verdi Luca'] },
        { id: 4, nome: 'Box A', palazzina: null, scala: null, proprietari: ['Rossi Mario'] },
        { id: 5, nome: 'Box B', palazzina: null, scala: null, proprietari: ['Bianchi Anna'] },
        { id: 6, nome: 'Box C', palazzina: null, scala: null, proprietari: ['Verdi Luca'] },
        { id: 7, nome: 'Box D', palazzina: null, scala: null, proprietari: [] },
    ],
    tabelle: [
        { id: 10, nome: 'Proprietà', decimali: 2, valori: { '1': '180.00', '2': '160.00', '3': '170.00', '4': '12.50', '5': '10.00', '6': '17.50' } },
        { id: 11, nome: 'Scala A', decimali: 2, valori: { '1': '500.00', '2': '500.00' } },
    ],
    predefinita: 10,
};

// Il primo montaggio importa tutta la finestra: con molte prove in parallelo supera i 5 secondi di base.
vi.setConfig({ testTimeout: 30000 });

const Dialog = { template: '<div><slot /></div>' };
/** La finestra di fuori: si può farle dire che si chiude (Esc, clic fuori, croce), come fa la vera. */
const DialogRadice = { name: 'DialogRadice', props: ['open'], emits: ['update:open'], template: '<div><slot /></div>' };
let w: VueWrapper | null = null;

async function monta(opzioni: { contesto?: 'voce' | 'pagina'; importo?: number } = {}) {
    w = mount((await import('./TabellaConAlcuneUnitaDialog.vue')).default, {
        attachTo: document.body,
        props: { open: true, condominioId: 3, contesto: opzioni.contesto ?? 'voce', importoCentesimi: opzioni.importo ?? 0 },
        global: { stubs: { Dialog: DialogRadice, DialogContent: Dialog, DialogHeader: Dialog, DialogTitle: Dialog, DialogDescription: Dialog, DialogFooter: Dialog } },
    });
    await flushPromises();

    return w;
}

const el = (selettore: string) => w!.find(selettore);
const testo = (selettore: string) => el(selettore).text().replace(/\s+/g, ' ');
const clic = async (selettore: string) => { await el(selettore).trigger('click'); await flushPromises(); };
/** Spunta un'unità dalla sua casella. */
const spunta = async (id: number) => { await w!.find(`[data-test="unita-${id}"] [role="checkbox"]`).trigger('click'); await flushPromises(); };
const spuntate = () => w!.findAll('[role="checkbox"][data-state="checked"]').length;
const righe = () => w!.findAll('[data-test="anteprima-riga"]').map((r) => r.findAll('span').map((c) => c.text()).join(' ').replace(/\s+/g, ' '));
/** Il tempo che il server si prende per dire se la tabella c'è già (250 ms). */
const dopoIlControllo = async () => { await vi.advanceTimersByTimeAsync(300); await flushPromises(); };

beforeEach(() => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    chiamate.get = []; chiamate.post = []; chiamate.router = []; chiamate.visite = []; chiamate.esistente = null; chiamate.rifiuto = null; chiamate.guastoDati = false; chiamate.guastoControllo = false;
    chiamate.trattieni = false; chiamate.sblocca = null; chiamate.reteCaduta = false;
});
afterEach(() => { w?.unmount(); w = null; vi.useRealTimers(); document.body.innerHTML = ''; });

describe('le unità e le scorciatoie', () => {
    test('legge le unità del condominio, raggruppate per scala, con i proprietari e i millesimi della tabella scelta a destra', async () => {
        await monta();
        expect(chiamate.get).toEqual(['/gestionale.tabelle.con-alcune-unita.dati/3']);
        expect(w!.findAll('[data-test="gruppo-titolo"]').map((g) => g.text())).toEqual(['Scala A', 'Scala B', 'Senza scala']);
        expect(testo('[data-test="unita-4"]')).toContain('Box A');
        expect(testo('[data-test="unita-4"]')).toContain('Rossi Mario');
        expect(testo('[data-test="unita-4"] [data-test="unita-millesimi"]')).toBe('12.50');
        // Box D non ha millesimi nella tabella scelta: un trattino, non uno zero.
        expect(testo('[data-test="unita-7"] [data-test="unita-millesimi"]')).toBe('—');
        expect(testo('[data-test="alcune-unita-conto"]')).toBe('A destra i millesimi di «Proprietà» · nessuna unità scelta');
    });

    test('«Tutte», «Scala …» e «Nessuna» spuntano e tolgono i gruppi; poi si toglie una a una', async () => {
        await monta();
        expect(w!.findAll('[data-test^="scorciatoia-"]').map((b) => b.text())).toEqual(['Tutte', 'Scala A', 'Scala B', 'Nessuna']);

        await clic('[data-test="scorciatoia-scala-1"]');
        expect(spuntate()).toBe(2);
        await clic('[data-test="scorciatoia-scala-2"]');
        expect(spuntate()).toBe(3);
        await spunta(1);
        expect(spuntate()).toBe(2);
        await clic('[data-test="scorciatoia-tutte"]');
        expect(spuntate()).toBe(7);
        await clic('[data-test="scorciatoia-nessuna"]');
        expect(spuntate()).toBe(0);
        expect(testo('[data-test="alcune-unita-conto"]')).toContain('nessuna unità scelta');
    });

    test('le scorciatoie senza unità non si mostrano: senza scale restano «Tutte» e «Nessuna»', async () => {
        const dati = DATI.unita;
        DATI.unita = dati.map((u) => ({ ...u, scala: null }));
        try {
            await monta();
            expect(w!.findAll('[data-test^="scorciatoia-"]').map((b) => b.text())).toEqual(['Tutte', 'Nessuna']);
        } finally {
            DATI.unita = dati;
        }
    });
});

describe('il nome proposto', () => {
    test('segue le unità: «Box A e C»; una scala intera, «Scala A»', async () => {
        await monta();
        await spunta(4);
        expect((el('[data-test="alcune-unita-nome"]').element as HTMLInputElement).value).toBe('Box A');
        await spunta(6);
        expect((el('[data-test="alcune-unita-nome"]').element as HTMLInputElement).value).toBe('Box A e C');
        await clic('[data-test="scorciatoia-nessuna"]');
        await clic('[data-test="scorciatoia-scala-1"]');
        expect((el('[data-test="alcune-unita-nome"]').element as HTMLInputElement).value).toBe('Scala A');
    });

    test('scritto a mano, il nome non segue più le unità; svuotato, torna a seguirle', async () => {
        await monta();
        await spunta(4);
        await el('[data-test="alcune-unita-nome"]').setValue('Tetto dei box');
        await spunta(6);
        expect((el('[data-test="alcune-unita-nome"]').element as HTMLInputElement).value).toBe('Tetto dei box');
        await el('[data-test="alcune-unita-nome"]').setValue('');
        // La casella vuota resta vuota mentre si scrive, e «Crea e usa» è spento; uscendo dalla casella torna il nome delle unità.
        expect((el('[data-test="alcune-unita-nome"]').element as HTMLInputElement).value).toBe('');
        expect(el('[data-test="alcune-unita-conferma"]').attributes('disabled')).toBeDefined();
        await el('[data-test="alcune-unita-nome"]').trigger('blur');
        expect((el('[data-test="alcune-unita-nome"]').element as HTMLInputElement).value).toBe('Box A e C');
    });
});

describe('quanto paga ognuno', () => {
    test('sull\'importo della voce: € 125,00 e € 175,00 sui € 300,00, il totale torna', async () => {
        await monta({ importo: 30000 });
        await spunta(4); await spunta(6);
        expect(testo('[data-test="anteprima-titolo"]')).toBe('Quanto paga ognuno, su € 300,00 della voce');
        expect(righe()).toEqual(['Box A · Rossi Mario 12.50 41,67 % € 125,00', 'Box C · Verdi Luca 17.50 58,33 % € 175,00']);
        expect(el('[data-test="anteprima-totale"]').findAll('span').map((c) => c.text()).join(' ')).toBe('Totale 30.00 100 % € 300,00');
    });

    test('senza un importo nella voce, su € 100,00', async () => {
        await monta();
        await spunta(4); await spunta(6);
        expect(testo('[data-test="anteprima-titolo"]')).toBe('Quanto paga ognuno, su € 100,00');
        expect(w!.findAll('[data-test="anteprima-paga"]').map((c) => c.text())).toEqual(['€ 41,67', '€ 58,33']);
        expect(testo('[data-test="anteprima-totale-euro"]')).toBe('€ 100,00');
    });

    test('in parti uguali: 1 a testa e € 150,00 ciascuno, con l\'avviso dell\'art. 1123 c.c. e nessuna sentenza', async () => {
        await monta({ importo: 30000 });
        await spunta(4); await spunta(6);
        expect(w!.find('[data-test="avviso-parti-uguali"]').exists()).toBe(false);
        await clic('[data-test="modo-uguali"]');
        expect(righe()).toEqual(['Box A · Rossi Mario 1.00 50,00 % € 150,00', 'Box C · Verdi Luca 1.00 50,00 % € 150,00']);
        expect(testo('[data-test="avviso-parti-uguali"]')).toBe('In parti uguali solo se lo prevede il regolamento o un accordo di tutti i condòmini. Altrimenti la spesa si divide secondo i millesimi (art. 1123 c.c.).');
    });

    test('tre unità, € 100,00 in parti uguali: 33,34, 33,33 e 33,33, il totale torna a € 100,00', async () => {
        await monta();
        await spunta(4); await spunta(5); await spunta(6);
        await clic('[data-test="modo-uguali"]');
        expect(w!.findAll('[data-test="anteprima-paga"]').map((c) => c.text())).toEqual(['€ 33,34', '€ 33,33', '€ 33,33']);
        expect(testo('[data-test="anteprima-totale-euro"]')).toBe('€ 100,00');
    });

    test('«Riporta a 1000»: 416.67 e 583.33, e in parti uguali 500.00 e 500.00', async () => {
        await monta({ importo: 30000 });
        await spunta(4); await spunta(6);
        await w!.find('[data-test="riporta-a-1000"]').trigger('click');
        await flushPromises();
        expect(w!.findAll('[data-test="anteprima-valore"]').map((c) => c.text())).toEqual(['416.67', '583.33']);
        expect(el('[data-test="anteprima-totale"]').findAll('span').map((c) => c.text())).toContain('1000.00');
        // Le cifre in euro non cambiano: la proporzione è la stessa.
        expect(w!.findAll('[data-test="anteprima-paga"]').map((c) => c.text())).toEqual(['€ 125,00', '€ 175,00']);
        await clic('[data-test="modo-uguali"]');
        expect(w!.findAll('[data-test="anteprima-valore"]').map((c) => c.text())).toEqual(['500.00', '500.00']);
    });
});

describe('un\'unità senza millesimi', () => {
    test('si dice con il suo nome e «Crea e usa» è spento; in parti uguali l\'avviso sparisce', async () => {
        await monta();
        await spunta(4); await spunta(7);
        expect(testo('[data-test="avviso-senza-millesimi"]')).toBe('Box D non ha millesimi in «Proprietà»: toglila dalla scelta o scegli «In parti uguali».');
        expect(el('[data-test="alcune-unita-conferma"]').attributes('disabled')).toBeDefined();
        await clic('[data-test="modo-uguali"]');
        expect(w!.find('[data-test="avviso-senza-millesimi"]').exists()).toBe(false);
        expect(el('[data-test="alcune-unita-conferma"]').attributes('disabled')).toBeUndefined();
    });

    test('con due unità la frase è al plurale, con il nome della tabella scelta', async () => {
        await monta();
        // «Scala A» (la tabella 11) ha i valori solo dei due interni: i due box non ne hanno.
        await w!.findComponent({ name: 'VSelectFinto' }).vm.$emit('update:modelValue', 11);
        await spunta(4); await spunta(5);
        expect(testo('[data-test="avviso-senza-millesimi"]')).toBe('Box A e Box B non hanno millesimi in «Scala A»: toglile dalla scelta o scegli «In parti uguali».');
    });
});

describe('la tabella che c\'è già', () => {
    test('la finestra la propone: «Usa «Box A e C»» è il pulsante principale, «Crea lo stesso» resta; «Usa» la dà alla voce senza creare niente', async () => {
        chiamate.esistente = { id: 77, nome: 'Box A e C' };
        await monta();
        await spunta(4); await spunta(6);
        await dopoIlControllo();

        expect(testo('[data-test="tabella-gia-presente"]')).toBe('C\'è già la tabella «Box A e C» con queste unità e questi valori. Usala, così l\'elenco delle tabelle non si riempie di copie.');
        expect(el('[data-test="alcune-unita-usa"]').text()).toBe('Usa «Box A e C»');
        expect(el('[data-test="alcune-unita-crea-lo-stesso"]').text()).toBe('Crea lo stesso');
        expect(w!.find('[data-test="alcune-unita-conferma"]').exists()).toBe(false);
        // Il server ha ricevuto le unità, la tabella, il modo e «Riporta a 1000».
        const controllo = chiamate.post.find((c) => c.url.includes('controlla'))!;
        expect(controllo.dati).toEqual({ unita: [4, 6], modo: 'millesimi', tabella_partenza_id: 10, riporta_a_1000: false });

        await clic('[data-test="alcune-unita-usa"]');
        expect(w!.emitted('creata')).toEqual([[{ id: 77, nome: 'Box A e C', esistente: true }]]);
        expect(chiamate.post.filter((c) => !c.url.includes('controlla'))).toEqual([]);
    });

    test('«Crea lo stesso» crea una tabella nuova', async () => {
        chiamate.esistente = { id: 77, nome: 'Box A e C' };
        await monta();
        await spunta(4); await spunta(6);
        await dopoIlControllo();
        await clic('[data-test="alcune-unita-crea-lo-stesso"]');

        expect(chiamate.post.filter((c) => !c.url.includes('controlla'))).toHaveLength(1);
        expect(w!.emitted('creata')).toEqual([[{ id: 55, nome: 'Box A e C', esistente: false }]]);
    });

    test('dalla pagina «Tabelle» «Usa» apre i millesimi di quella tabella', async () => {
        chiamate.esistente = { id: 77, nome: 'Box A e C' };
        await monta({ contesto: 'pagina' });
        await spunta(4); await spunta(6);
        await dopoIlControllo();
        await clic('[data-test="alcune-unita-usa"]');

        expect(chiamate.visite).toEqual(['/gestionale.tabelle.quote.index/3/77']);
    });

    test('senza una tabella uguale non c\'è nessun avviso e il pulsante è «Crea e usa»', async () => {
        await monta();
        await spunta(4); await spunta(6);
        await dopoIlControllo();
        expect(w!.find('[data-test="tabella-gia-presente"]').exists()).toBe(false);
        expect(el('[data-test="alcune-unita-conferma"]').text()).toBe('Crea e usa');
    });
});

describe('le due strade', () => {
    test('dalla voce: una chiamata JSON con le unità, la tabella, il modo, «Riporta a 1000» e il nome; la tabella nata torna alla voce e il router non si muove', async () => {
        await monta({ importo: 30000 });
        await spunta(4); await spunta(6);
        await clic('[data-test="alcune-unita-conferma"]');

        const invio = chiamate.post.find((c) => !c.url.includes('controlla'))!;
        expect(invio.url).toBe('/gestionale.tabelle.con-alcune-unita.store/3');
        expect(invio.dati).toEqual({ unita: [4, 6], modo: 'millesimi', tabella_partenza_id: 10, riporta_a_1000: false, nome: 'Box A e C' });
        expect(w!.emitted('creata')).toEqual([[{ id: 55, nome: 'Box A e C', esistente: false }]]);
        expect(w!.emitted('update:open')).toEqual([[false]]);
        expect(chiamate.router).toEqual([]);
    });

    test('dalla pagina «Tabelle» il pulsante è «Crea» e la richiesta è del router, che segue la risposta del server', async () => {
        await monta({ contesto: 'pagina' });
        await spunta(4); await spunta(6);
        await w!.find('[data-test="riporta-a-1000"]').trigger('click');
        expect(el('[data-test="alcune-unita-conferma"]').text()).toBe('Crea');
        await clic('[data-test="alcune-unita-conferma"]');

        expect(chiamate.router).toEqual([{ url: '/gestionale.tabelle.con-alcune-unita.store/3', dati: { unita: [4, 6], modo: 'millesimi', tabella_partenza_id: 10, riporta_a_1000: true, nome: 'Box A e C' } }]);
        expect(chiamate.post.filter((c) => !c.url.includes('controlla'))).toEqual([]);
        expect(w!.emitted('creata')).toBeUndefined();
    });

    test('in parti uguali la richiesta lo dice', async () => {
        await monta();
        await spunta(4); await spunta(6);
        await clic('[data-test="modo-uguali"]');
        await clic('[data-test="alcune-unita-conferma"]');

        expect(chiamate.post.find((c) => !c.url.includes('controlla'))!.dati).toMatchObject({ modo: 'uguali', unita: [4, 6] });
    });

    test('senza unità «Crea e usa» è spento; un nome di soli spazi non vale e torna quello delle unità', async () => {
        await monta();
        expect(el('[data-test="alcune-unita-conferma"]').attributes('disabled')).toBeDefined();
        await spunta(4);
        expect(el('[data-test="alcune-unita-conferma"]').attributes('disabled')).toBeUndefined();
        await el('[data-test="alcune-unita-nome"]').setValue('   ');
        expect(el('[data-test="alcune-unita-conferma"]').attributes('disabled')).toBeDefined();
        await el('[data-test="alcune-unita-nome"]').trigger('blur');
        expect((el('[data-test="alcune-unita-nome"]').element as HTMLInputElement).value).toBe('Box A');
        await clic('[data-test="scorciatoia-nessuna"]');
        expect(el('[data-test="alcune-unita-conferma"]').attributes('disabled')).toBeDefined();
    });

    test('un rifiuto del server (422) si legge sotto le unità, e la finestra resta aperta', async () => {
        chiamate.rifiuto = { status: 422, data: { errors: { unita: ['Box D non ha millesimi in «Proprietà»: toglila dalla scelta o scegli «In parti uguali».'] } } };
        await monta();
        await spunta(4); await spunta(6);
        await clic('[data-test="alcune-unita-conferma"]');

        expect(testo('[data-test="errore-unita"]')).toContain('Box D non ha millesimi');
        expect(w!.emitted('creata')).toBeUndefined();
        expect(w!.emitted('update:open')).toBeUndefined();
    });

    test('un guasto qualunque non lascia a metà: la frase dice che non è cambiato niente', async () => {
        chiamate.rifiuto = { status: 500, data: { message: 'Non sono riuscito a creare la tabella: non ho cambiato niente.' } };
        await monta();
        await spunta(4);
        await clic('[data-test="alcune-unita-conferma"]');

        expect(testo('[data-test="errore-generale"]')).toBe('Non sono riuscito a creare la tabella: non ho cambiato niente.');
        expect(w!.emitted('creata')).toBeUndefined();
    });
});

describe('«Riporta a 1000» con un valore piccolo (scettico 2b, M3)', () => {
    /** Una tabella con un valore da un millesimo su mille (Box C): a due decimali andrebbe a zero. Un'altra a zero decimali, 5997, 4000 e 3. */
    const conTabelle = (id: number, tabella: { nome: string; decimali: number; valori: Record<string, string> }) => {
        const prima = { tabelle: DATI.tabelle, predefinita: DATI.predefinita };
        DATI.tabelle = [...DATI.tabelle, { id, ...tabella }];
        DATI.predefinita = id;

        return () => { DATI.tabelle = prima.tabelle; DATI.predefinita = prima.predefinita; };
    };

    test('la frase dice l\'unità e la strada, «Crea e usa» è spento, il server non è interrogato; togliendo «Riporta a 1000» si può creare', async () => {
        const ripristina = conTabelle(12, { nome: 'Piccola', decimali: 2, valori: { '4': '1000.00', '6': '0.001' } });
        await monta({ importo: 1000000 });
        ripristina();
        await spunta(4); await spunta(6);
        await clic('[data-test="riporta-a-1000"]');
        await dopoIlControllo();

        expect(testo('[data-test="avviso-riporta-a-zero"]')).toBe('Con «Riporta a 1000» Box C andrebbe a 0 e non pagherebbe niente: togli «Riporta a 1000» o toglila dalla scelta.');
        expect(el('[data-test="alcune-unita-conferma"]').attributes('disabled')).toBeDefined();
        expect(chiamate.post.filter((c) => c.url.includes('controlla'))).toEqual([]);
        await clic('[data-test="riporta-a-1000"]');
        expect(w!.find('[data-test="avviso-riporta-a-zero"]').exists()).toBe(false);
        expect(el('[data-test="alcune-unita-conferma"]').attributes('disabled')).toBeUndefined();
    });

    test('con due decimali la cantina da 3 su 10.000 resta 0.30 e paga: la tabella nuova ha due decimali anche se quella di partenza ne ha zero', async () => {
        const ripristina = conTabelle(13, { nome: 'Decimillesimi', decimali: 0, valori: { '4': '5997', '5': '4000', '6': '3' } });
        await monta({ importo: 1000000 });
        ripristina();
        await spunta(4); await spunta(5); await spunta(6);
        await clic('[data-test="riporta-a-1000"]');

        expect(w!.find('[data-test="avviso-riporta-a-zero"]').exists()).toBe(false);
        expect(w!.findAll('[data-test="anteprima-valore"]').map((c) => c.text())).toEqual(['599.70', '400.00', '0.30']);
        expect(w!.findAll('[data-test="anteprima-paga"]').map((c) => c.text())).toEqual(['€ 5.997,00', '€ 4.000,00', '€ 3,00']);
    });
});

describe('mentre la tabella si crea (scettico 2b, B6 e B7)', () => {
    test('la finestra non si chiude (Esc, clic fuori, croce) e «Usa» e Invio sono spenti; a creazione finita si chiude', async () => {
        chiamate.trattieni = true;
        chiamate.esistente = { id: 77, nome: 'Box A e C' };
        await monta();
        await spunta(4); await spunta(6);
        await dopoIlControllo();
        await clic('[data-test="alcune-unita-crea-lo-stesso"]');

        const radice = w!.findComponent({ name: 'DialogRadice' });
        radice.vm.$emit('update:open', false);
        await flushPromises();
        expect(w!.emitted('update:open')).toBeUndefined();
        expect(el('[data-test="alcune-unita-usa"]').attributes('disabled')).toBeDefined();
        await el('[data-test="alcune-unita-nome"]').trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(w!.emitted('creata')).toBeUndefined();
        expect(chiamate.post.filter((c) => !c.url.includes('controlla'))).toHaveLength(1);

        chiamate.sblocca!();
        await flushPromises();
        expect(w!.emitted('creata')).toHaveLength(1);
        expect(w!.emitted('update:open')).toEqual([[false]]);
    });

    test('a riposo la finestra si chiude come sempre', async () => {
        await monta();
        w!.findComponent({ name: 'DialogRadice' }).vm.$emit('update:open', false);
        await flushPromises();

        expect(w!.emitted('update:open')).toEqual([[false]]);
    });

    test('la sessione scaduta (419 o 401) dice una frase in italiano', async () => {
        chiamate.rifiuto = { status: 419, data: { message: 'CSRF token mismatch.' } };
        await monta();
        await spunta(4);
        await clic('[data-test="alcune-unita-conferma"]');

        expect(testo('[data-test="errore-generale"]')).toBe('La sessione è scaduta: ricarica la pagina e accedi di nuovo, poi riprova.');
    });

    test('un errore senza un testo nostro (in inglese) non si mostra com\'è: una frase in italiano che manda a guardare fra le tabelle', async () => {
        chiamate.rifiuto = { status: 500, data: { message: 'Server Error' } };
        await monta();
        await spunta(4);
        await clic('[data-test="alcune-unita-conferma"]');

        expect(testo('[data-test="errore-generale"]')).toBe('Non sono riuscito a creare la tabella. Guarda fra le tabelle prima di riprovare.');
    });

    test('la rete che cade durante la creazione non dice «non ho cambiato niente»: non si sa se la tabella è nata', async () => {
        chiamate.reteCaduta = true;
        await monta();
        await spunta(4);
        await clic('[data-test="alcune-unita-conferma"]');

        expect(testo('[data-test="errore-generale"]')).toBe('Non so se la tabella è nata: guarda fra le tabelle prima di riprovare.');
        expect(testo('[data-test="errore-generale"]')).not.toContain('non ho cambiato niente');
    });
});

describe('la tabella di partenza', () => {
    test('è la generale che il server propone; cambiarla cambia i millesimi a destra e i valori', async () => {
        await monta({ importo: 10000 });
        await spunta(1); await spunta(2);
        expect(w!.findAll('[data-test="anteprima-valore"]').map((c) => c.text())).toEqual(['180.00', '160.00']);

        const menu = w!.findComponent({ name: 'VSelectFinto' });
        expect(menu.props('modelValue')).toBe(10);
        expect((menu.props('options') as { nome: string }[]).map((t) => t.nome)).toEqual(['Proprietà', 'Scala A']);
        await menu.vm.$emit('update:modelValue', 11);
        await flushPromises();
        expect(w!.findAll('[data-test="anteprima-valore"]').map((c) => c.text())).toEqual(['500.00', '500.00']);
        expect(testo('[data-test="alcune-unita-conto"]')).toContain('A destra i millesimi di «Scala A»');
    });
});

describe('la forma della finestra, per uno schermo da portatile (1280 × 720)', () => {
    test('è alta al massimo quanto lo schermo, il corpo scorre e l\'intestazione e i pulsanti stanno fuori dal corpo', async () => {
        await monta();
        const finestra = el('[data-test="alcune-unita-finestra"]');
        const corpo = el('[data-test="alcune-unita-corpo"]');
        // Alta al più come lo schermo meno il margine, in colonna: l'intestazione sopra, il corpo che scorre, i pulsanti sotto.
        expect(finestra.classes()).toEqual(expect.arrayContaining(['flex', 'flex-col', 'max-h-[calc(100vh-2rem)]']));
        expect(corpo.classes()).toEqual(expect.arrayContaining(['overflow-y-auto', 'min-h-0', 'flex-1']));
        // I pulsanti non sono dentro il corpo che scorre.
        expect(corpo.find('[data-test="alcune-unita-conferma"]').exists()).toBe(false);
        expect(corpo.find('[data-test="alcune-unita-annulla"]').exists()).toBe(false);
        expect(finestra.find('[data-test="alcune-unita-conferma"]').exists()).toBe(true);
        // L'elenco delle unità ha un'altezza sua: con un condominio grande non allunga la finestra.
        expect(el('[data-test="alcune-unita-elenco"]').classes()).toEqual(expect.arrayContaining(['overflow-y-auto']));
    });
});

describe('quando le unità non si leggono', () => {
    test('un condominio senza unità lo dice, senza elenco', async () => {
        const dati = DATI.unita;
        DATI.unita = [];
        try {
            await monta();
            expect(w!.find('[data-test="alcune-unita-vuoto"]').exists()).toBe(true);
            expect(w!.find('[data-test="alcune-unita-elenco"]').exists()).toBe(false);
        } finally {
            DATI.unita = dati;
        }
    });
});

describe('i rami di guasto e di condominio povero', () => {
    test('se le unità non si leggono lo dice e non mostra né elenco né pulsante di creazione', async () => {
        chiamate.guastoDati = true;
        await monta();

        expect(w!.find('[data-test="alcune-unita-errore-carico"]').exists()).toBe(true);
        expect(w!.find('[data-test="alcune-unita-elenco"]').exists()).toBe(false);
    });

    test('senza nessuna tabella in millesimi parte da «In parti uguali» e crea lo stesso', async () => {
        const tabelle = DATI.tabelle; const predefinita = DATI.predefinita;
        DATI.tabelle = []; DATI.predefinita = null as never;
        try {
            await monta();
            await spunta(4); await spunta(6);
            expect(w!.find('[data-test="avviso-parti-uguali"]').exists()).toBe(true);
            expect(w!.find('[data-test="avviso-senza-millesimi"]').exists()).toBe(false);
            expect(el('[data-test="alcune-unita-conferma"]').attributes('disabled')).toBeUndefined();
        } finally {
            DATI.tabelle = tabelle; DATI.predefinita = predefinita;
        }
    });

    test('se il controllo del server non risponde, non c\'è nessun avviso e si può creare', async () => {
        chiamate.guastoControllo = true;
        await monta();
        await spunta(4); await spunta(6);
        await dopoIlControllo();

        expect(w!.find('[data-test="tabella-gia-presente"]').exists()).toBe(false);
        expect(el('[data-test="alcune-unita-conferma"]').attributes('disabled')).toBeUndefined();
    });
});

describe('i ritocchi della prova a video', () => {
    test('il nome proposto non ripete quello di una tabella che c\'è già', async () => {
        (DATI as Record<string, unknown>).nomi = ['Proprietà', 'Scala A'];
        await monta();
        await clic('[data-test="scorciatoia-scala-1"]');
        delete (DATI as Record<string, unknown>).nomi;

        expect((el('[data-test="alcune-unita-nome"]').element as HTMLInputElement).value).toBe('Scala A (2)');
    });

    test('Invio nel nome usa la tabella che c\'è già, e non ne crea una copia', async () => {
        chiamate.esistente = { id: 77, nome: 'Box A e C' };
        await monta();
        await spunta(4);
        await spunta(6);
        await dopoIlControllo();
        await el('[data-test="alcune-unita-nome"]').trigger('keydown', { key: 'Enter' });
        await flushPromises();

        expect(w!.emitted('creata')).toEqual([[{ id: 77, nome: 'Box A e C', esistente: true }]]);
        expect(chiamate.post.filter((c) => !c.url.includes('controlla'))).toEqual([]);
    });

    test('una risposta del controllo arrivata dopo «Nessuna» non parla più di una tabella', async () => {
        chiamate.esistente = { id: 77, nome: 'Box A e C' };
        await monta();
        await spunta(4);
        await vi.advanceTimersByTimeAsync(260);
        await clic('[data-test="scorciatoia-nessuna"]');
        await dopoIlControllo();

        expect(el('[data-test="tabella-gia-presente"]').exists()).toBe(false);
    });

    test('l\'altezza è fissa: le caselle non si spostano mentre si spuntano', async () => {
        await monta();

        expect(el('[data-test="alcune-unita-finestra"]').classes()).toEqual(expect.arrayContaining(['h-[780px]', 'max-h-[calc(100vh-2rem)]']));
    });

    test('in un condominio senza palazzine e senza scale il titolo «Senza scala» non c\'è', async () => {
        const prima = DATI.unita;
        DATI.unita = prima.filter((u) => u.scala === null);
        await monta();
        DATI.unita = prima;

        expect(w!.findAll('[data-test="gruppo-titolo"]')).toHaveLength(0);
        expect(w!.findAll('[data-test^="unita-"][data-test$="4"]').length).toBeGreaterThan(0);
    });
});
