// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La pagina «Approva il 2026» (1.13.0-beta.3, tappa 5), montata con le props del contratto fra server e pagina.
 *
 * - i passi arrivano dal server e la strada si numera su quelli che ci sono;
 * - «Avanti» resta spento finché le scelte del passo non sono fatte; il riparto non detto ha le sue due voci e l'avviso sull'art. 63;
 * - l'ultimo passo manda le scelte, e un rifiuto riapre il passo dove si risolve;
 * - l'avviso della decisione 1309 avvisa e non ferma; le fatture attese e il prospetto stanno nel passo «Controlli», e il conteggio li somma ai controlli.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { nextTick, ref } from 'vue';

const chiamate = vi.hoisted(() => ({ post: [] as Array<{ url: string; dati: unknown; opzioni: any }>, get: [] as Array<{ url: string; dati: unknown; opzioni: any }>, reload: [] as Array<{ opzioni: any }> }));
const errori = vi.hoisted(() => ({ valore: {} as Record<string, string> }));
vi.mock('@inertiajs/vue3', async (originale) => {
    const vero = await originale<typeof import('@inertiajs/vue3')>();

    return {
        ...vero,
        useRemember: (valore: unknown) => ref(valore),
        Head: { template: '<span />' },
        Deferred: { template: '<div><slot /></div>' },
        Link: { props: ['href', 'prefetch'], template: '<a :href="href"><slot /></a>' },
        router: { post: (url: string, dati: unknown, opzioni: any) => { chiamate.post.push({ url, dati, opzioni }); }, get: (url: string, dati: unknown, opzioni: any) => { chiamate.get.push({ url, dati, opzioni }); }, reload: (opzioni: any) => { chiamate.reload.push({ opzioni }); } },
        usePage: () => ({ url: '/admin/gestionale/12/esercizi/5/approva', props: { flash: {}, errors: errori.valore, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
    };
});

(globalThis as unknown as { route: unknown }).route = (nome: [string, unknown] | string, p: Record<string, unknown> = {}) => `/${Array.isArray(nome) ? nome[0] : nome}/${Object.values(p).join('/')}`;

const Pagina = (await import('./ApprovaEsercizio.vue')).default;

const PASSI = [
    { chiave: 'delibera', nome: 'La delibera', sotto: 'sotto delibera' },
    { chiave: 'controlli', nome: 'Controlli', sotto: 'sotto controlli' },
    { chiave: 'rate', nome: 'Rate non pagate', sotto: 'sotto rate' },
    { chiave: 'conferma', nome: 'Conferma', sotto: 'sotto conferma' },
];

const CONFERMA = {
    rinviato: false, mancano: [], si_puo: true, riporto: { totale: 40000, conguaglio: 20000, non_pagate: 20000, mai_emesse: 0, persone: 2 }, proposta: null,
    gestioni_finite: [], fuori: [], risultato: [], in_corso: [], senza_piano: [], blocco: { dal: null, perche: 'senza_assemblea', frase: 'Il giorno del blocco si propone quando l\'assemblea ha deliberato.' },
    pulsante: 'Approva il 2026', rinviato_prima: false,
};

const PROPS = {
    condominio: { id: 12, nome: 'Via Roma 12' },
    modo: 'approva', oggetto: { id: 5, nome: 'Esercizio 2026', il: 'il 2026', anno: '2026' }, nuovo: { id: 6, nome: 'Esercizio 2027', anno: '2027' },
    passi: PASSI, riparto: 'si', scelte: {},
    delibera: {
        versione: { numero: 1, data: '2027-02-10', verbale: '3', verbale_documento_id: null },
        rendiconto: { esito: 'si', frase: 'ok' }, riparto: { esito: 'si', data: null, verbale: null, frase: 'Il riparto è approvato.' },
        confronto: { cambiato: false, frase: null, persone_cambiate: 0, persone: [], scritture: [] }, fuori: [], avviso_dell_anno_prima: null,
    },
    controlli: [
        { chiave: 'tornano', livello: 'a_posto', frase: '14 controlli del rendiconto tornano.', dettaglio: null, collegamento: null },
        { chiave: 'fatture_da_pagare', livello: 'per_sapere', frase: 'A oggi restano da pagare 2 fatture per € 500,00.', dettaglio: null, collegamento: null },
        { chiave: 'sforo_delle_voci', livello: 'da_guardare', frase: '1 voce ordinaria ha superato il preventivo di € 200,00.', dettaglio: null, collegamento: { etichetta: 'Apri i controlli', href: '/c' } },
    ],
    fatture_attese: { anno: '2026', anno_prima: '2025', confronto_non_fatto: null, righe: [] }, prospetto: null,
    decidere: { carte: [], da_scegliere: 0, indirizzo_emissione: '/piani' },
    rate_non_pagate: { totale: 20000, scelta: null, frase: 'Ci sono rate emesse e non pagate per € 200,00.', sceglie_gia_fatta: false, chi: [], esempio: { nome: 'Bianchi', unita: 'Interno 1', non_pagate: 20000, restano: 10000, nel_saldo: 30000, saldo_gestione: 'Contabilità generale', gestione: 'Contabilità generale', rate: 'La rata 4 del 2026' } },
    conferma: CONFERMA,
    indirizzi: { pagina: '/admin/gestionale/12/esercizi/5/approva', approva: '/admin/gestionale/12/esercizi/5/approva', elenco: '/admin/gestionale/12/esercizi', riallinea_fondi: '/riallinea', piani_del_nuovo: '/piani' },
};

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; chiamate.post = []; chiamate.get = []; chiamate.reload = []; errori.valore = {}; document.body.innerHTML = ''; });

function monta(altre: Record<string, unknown> = {}) {
    w = mount(Pagina, {
        props: { ...PROPS, ...altre } as never,
        global: { stubs: { GestionaleLayout: { template: '<div><slot /></div>' }, Alert: true, ApprovaEsercizioGuide: true, MoneyInput: true, SuggerimentoDellaI: true } },
        attachTo: document.body,
    });

    return w;
}
const avanti = () => w!.get('[data-azione="avanti"]');
const frase = () => w!.get('[data-testid="frase-del-passo"]').text();

describe('i passi', () => {
    test('la strada ha i passi del server, numerati di fila, e il primo è aperto', () => {
        monta();
        const voci = w!.findAll('[data-testid="strada"] li');

        expect(voci.map((v) => v.text())).toEqual(['1La delibera', '2Controlli', '3Rate non pagate', '4Conferma']);
        expect(w!.get('[data-testid="titolo-del-passo"]').text()).toBe('La delibera');
        expect(w!.find('[data-testid="passo-delibera"]').exists()).toBe(true);
    });

    test('un passo senza niente da dire non c\'è: senza «Rate non pagate» la strada ha tre passi', () => {
        monta({ passi: PASSI.filter((p) => p.chiave !== 'rate'), rate_non_pagate: null });

        expect(w!.findAll('[data-testid="strada"] li').map((v) => v.text())).toEqual(['1La delibera', '2Controlli', '3Conferma']);
    });

    test('un passo dopo quello raggiunto non si apre dalla strada', async () => {
        monta();
        await w!.findAll('[data-testid="strada"] li')[3].find('div').trigger('click');

        expect(w!.find('[data-testid="passo-delibera"]').exists()).toBe(true);
    });
});

describe('La delibera e i controlli', () => {
    test('l\'avviso dell\'anno prima avvisa, con il pulsante, e non ferma «Avanti»', () => {
        monta({ delibera: { ...PROPS.delibera, avviso_dell_anno_prima: { esercizio_id: 4, anno: '2025', etichetta: 'Riporta il conguaglio del 2025', href: '/admin/gestionale/12/esercizi/4/approva',
            frase: 'Il conguaglio del 2025 non è ancora riportato.', nota: 'Puoi approvare questo esercizio lo stesso.' } } });

        expect(w!.get('[data-testid="avviso-anno-prima"]').text()).toContain('Riporta il conguaglio del 2025');
        expect(w!.get('[data-azione="riporta-anno-prima"]').attributes('href')).toBe('/admin/gestionale/12/esercizi/4/approva');
        expect((avanti().element as HTMLButtonElement).disabled).toBe(false);
    });

    test('le righe fuori si leggono con il motivo e il collegamento', () => {
        monta({ delibera: { ...PROPS.delibera, fuori: [{ nome: 'Rossi', unita: 'Interno 2', gestione: 'Ordinaria', perche: 'senza_cifra', frase: 'Non ha una cifra.', spesa: 10000, href: '/conguaglio' }] } });

        expect(w!.get('[data-testid="righe-fuori"]').text()).toContain('Non ha una cifra.');
    });

    test('i controlli hanno il badge del loro livello, e senza fatture attese né prospetto non c\'è altro', async () => {
        monta();
        await avanti().trigger('click');
        const badge = w!.findAll('[data-testid="badge-del-controllo"]').map((b) => b.text());

        expect(badge).toEqual(['A posto', 'Per sapere', 'Da guardare']);
        expect(w!.find('[data-fattura-attesa]').exists()).toBe(false);
        expect(w!.find('[data-testid="prospetto"]').exists()).toBe(false);
        expect(w!.get('[data-testid="conteggio-da-guardare"]').text()).toBe('1 da guardare, nessuno ferma');
    });

    const FATTURE = {
        anno: '2026', anno_prima: '2025', confronto_non_fatto: null,
        righe: [{ voce_id: 7, voce: 'Luce', prima: 12, adesso: 11, frase: 'Luce: 12 fatture nel 2025, 11 nel 2026', href: '/fatture',
            fornitori: [{ nome: 'Enel', prima: 12, adesso: 6 }, { nome: 'Iren', prima: 0, adesso: 5 }] }],
    };
    const PROSPETTO = {
        da: { id: 5, nome: 'Esercizio 2026', anno: '2026', al: '2026-12-31' }, a: { id: 6, nome: 'Esercizio 2027', anno: '2027', dal: '2027-01-01' },
        portato: false, da_guardare: 2, condomini: null,
        voci: [{ chiave: 'banca_cassa', etichetta: 'Banca e cassa', prima: 1000, dopo: 1000, differenza: 0, torna: true, frase: null, href: null }],
    };

    test('le fatture attese sono righe «Da guardare» con i fornitori in grigio, e il collegamento', async () => {
        monta({ fatture_attese: FATTURE });
        await avanti().trigger('click');
        const riga = w!.get('[data-fattura-attesa="7"]');

        expect(riga.get('[data-testid="frase-fattura-attesa"]').text()).toBe('Luce: 12 fatture nel 2025, 11 nel 2026');
        expect(riga.get('[data-testid="fornitori-fattura-attesa"]').text()).toBe('Enel 12 → 6 · Iren 0 → 5');
        expect(riga.get('a').attributes('href')).toBe('/fatture');
        expect(riga.text()).toContain('Da guardare');
    });

    test('il confronto non fatto è una riga «Per sapere»', async () => {
        monta({ fatture_attese: { ...FATTURE, righe: [], confronto_non_fatto: 'Le voci non sono quelle dell\'anno prima.' } });
        await avanti().trigger('click');

        expect(w!.get('[data-testid="fatture-attese-non-fatto"]').text()).toContain('Per sapere');
        expect(w!.get('[data-testid="fatture-attese-non-fatto"]').text()).toContain('Le voci non sono quelle dell\'anno prima.');
    });

    test('il prospetto sta in fondo ai controlli, aperto, e il conteggio somma controlli, fatture e prospetto', async () => {
        monta({ fatture_attese: FATTURE, prospetto: PROSPETTO });
        await avanti().trigger('click');

        expect(w!.get('[data-testid="prospetto"] [data-test="prospetto-da-guardare"]').text()).toBe('2 da guardare');
        expect(w!.find('[data-testid="prospetto"] [data-test="prospetto-tabella"]').exists()).toBe(true);
        expect(w!.get('[data-testid="conteggio-da-guardare"]').text()).toBe('4 da guardare, nessuno ferma');
    });

    test('«Stampa» del prospetto porta alla stampa dell\'esercizio che si approva', async () => {
        monta({ prospetto: PROSPETTO });
        await avanti().trigger('click');

        expect(w!.get('[data-testid="prospetto"] [data-test="prospetto-stampa"]').attributes('href')).toMatch(/prospetto\.stampa\/12\/5$/);
    });

    test('il prospetto differito non c\'è ancora: il conteggio non lo conta e la pagina non si rompe', async () => {
        monta({ prospetto: undefined });
        await avanti().trigger('click');

        expect(w!.find('[data-test="prospetto-chiusura-apertura"]').exists()).toBe(false);
    });
});

describe('Da decidere e Rate non pagate', () => {
    const CARTE_RIPARTO = [{ chiave: 'riparto', da_scegliere: true, scelta: null, titolo: 'Il riparto: il verbale non lo dice', frase: 'Il verbale non parla del riparto.', avviso: 'Per l\'art. 63 delle disposizioni di attuazione.', persone: 3, netto: 130000 }];
    const PASSI_CON_CARTE = [PASSI[0], PASSI[1], { chiave: 'decidere', nome: 'Da decidere', sotto: 'sotto decidere' }, PASSI[2], PASSI[3]];

    test('il riparto non detto ha le due voci, l\'avviso e «Avanti» spento finché non si sceglie', async () => {
        monta({ passi: PASSI_CON_CARTE, riparto: 'non_detto', decidere: { carte: CARTE_RIPARTO, da_scegliere: 1, indirizzo_emissione: '/piani' } });
        await avanti().trigger('click');
        await avanti().trigger('click');

        expect(w!.get('[data-testid="passo-decidere"]').exists()).toBe(true);
        expect(w!.get('[data-testid="badge-della-carta"]').text()).toBe('Da scegliere');
        expect(w!.get('[data-testid="avviso-art-63"]').text()).toContain('art. 63');
        expect((avanti().element as HTMLButtonElement).disabled).toBe(true);
        expect(frase()).toBe('Manca 1 scelta');

        await w!.get('[data-scelta="aspetta"] input').setValue(true);
        expect(w!.get('[data-testid="badge-della-carta"]').text()).toBe('Scelto');
        expect((avanti().element as HTMLButtonElement).disabled).toBe(false);
    });

    test('la scheda del riparto ha il titolo, due radio nere con la riga che spiega e le cifre del riporto', async () => {
        monta({ passi: PASSI_CON_CARTE, riparto: 'non_detto', decidere: { carte: CARTE_RIPARTO, da_scegliere: 1, indirizzo_emissione: '/piani' } });
        await avanti().trigger('click');
        await avanti().trigger('click');

        expect(w!.get('[data-testid="frase-della-carta"]').text()).toBe('Il riparto: il verbale non lo dice');
        expect(w!.get('[data-scelta="riporta"]').text()).toBe('Riporta il conguaglio3 persone, € 1.300,00 netti, nel 2027. Resta scritto che il verbale non lo diceva');
        expect(w!.get('[data-scelta="aspetta"]').text()).toContain('i conguagli restano proposte, e li riporti dopo');
        const radio = w!.findAll('[data-testid="passo-decidere"] input[type="radio"]');
        expect(radio).toHaveLength(2);
        expect(radio.every((r) => r.classes().includes('accent-neutral-950'))).toBe(true);
    });

    test('scegliere il riparto rilegge con una visita parziale le schede, i passi e le rate non pagate', async () => {
        monta({ passi: PASSI_CON_CARTE, riparto: 'non_detto', decidere: { carte: CARTE_RIPARTO, da_scegliere: 1, indirizzo_emissione: '/piani' } });
        await avanti().trigger('click');
        await avanti().trigger('click');
        chiamate.get = [];
        await w!.get('[data-scelta="riporta"] input').setValue(true);
        await nextTick();

        const g = chiamate.get.at(-1)!;
        expect(g.opzioni).toMatchObject({ only: ['decidere', 'passi', 'rate_non_pagate', 'conferma'], preserveState: true, preserveScroll: true });
        expect(JSON.parse((g.dati as { scelte: string }).scelte)).toMatchObject({ riparto: 'riporta' });
    });

    test('il passo «Da decidere» non ha la spunta finché c\'è una scelta da fare, e la ha quando sono fatte', async () => {
        monta({ passi: PASSI_CON_CARTE, riparto: 'non_detto', decidere: { carte: CARTE_RIPARTO, da_scegliere: 1, indirizzo_emissione: '/piani' } });
        await avanti().trigger('click');
        await avanti().trigger('click');
        expect(w!.find('[data-passo="decidere"] [data-testid="spunta"]').exists()).toBe(false);
        expect(w!.find('[data-passo="decidere"] [data-testid="cerchio"]').classes()).toContain('bg-neutral-950');

        await w!.get('[data-scelta="aspetta"] input').setValue(true);
        await avanti().trigger('click');
        expect(w!.find('[data-passo="decidere"] [data-testid="spunta"]').exists()).toBe(true);
    });

    test('un inquilino con «Due importi» vuole anche l\'importo', async () => {
        const carta = { chiave: 'inquilino', da_scegliere: true, gestione_id: 1, immobile_id: 2, anagrafica_id: 3, nome: 'Verdi', unita: 'Interno 2', parte: 30000, a_chi: ['Galli'], scelta: null,
            importo_inquilino: null, nota: null, scelte: { proprietario_rimborsa: 'Rimborsa', inquilino: 'Al condominio', fra_loro: 'Non rimborsa', due_importi: 'Due importi' }, frase: 'Verdi non ha rate.' };
        monta({ passi: PASSI_CON_CARTE, decidere: { carte: [carta], da_scegliere: 1, indirizzo_emissione: '/piani' } });
        await avanti().trigger('click');
        await avanti().trigger('click');
        expect(w!.findAll('[data-carta="inquilino"] [data-scelta]').map((b) => b.find('.font-semibold').text())).toEqual(['Rimborsa', 'Al condominio', 'Non rimborsa', 'Due importi']);

        await w!.get('[data-scelta="due_importi"] input').setValue(true);
        expect(w!.find('[data-testid="due-importi"]').exists()).toBe(true);
        expect((avanti().element as HTMLButtonElement).disabled).toBe(true);
        await w!.get('[data-scelta="fra_loro"] input').setValue(true);
        expect((avanti().element as HTMLButtonElement).disabled).toBe(false);
    });

    test('le rate non pagate: due voci e un esempio vero; «Avanti» resta spento senza la scelta', async () => {
        monta();
        await avanti().trigger('click');
        await avanti().trigger('click');

        expect(w!.get('[data-testid="esempio-delle-rate"]').text()).toContain('Bianchi paga la rata 4 del 2026 dove è');
        expect((avanti().element as HTMLButtonElement).disabled).toBe(true);
        await w!.get('[data-scelta="nel_saldo"] input').setValue(true);
        expect((avanti().element as HTMLButtonElement).disabled).toBe(false);
    });
});

describe('D5: il «prima e dopo» mostra le cifre del server e non somma niente', () => {
    test('le due cifre sono quelle mandate (anche quando non sono la somma dei numeri dell\'esempio), con la gestione di arrivo', async () => {
        const esempio = { nome: 'Rossi', unita: 'Interno 1', non_pagate: 24000, restano: 152000, nel_saldo: 176000, saldo_gestione: 'Ordinaria 2026', gestione: 'Ordinaria 2025', rate: 'La rata 4 del 2025' };
        monta({ rate_non_pagate: { ...PROPS.rate_non_pagate, esempio } });
        await avanti().trigger('click');
        await avanti().trigger('click');

        const restano = w!.get('[data-testid="prima-e-dopo-restano"]').text();
        const nelSaldo = w!.get('[data-testid="prima-e-dopo-nel-saldo"]').text();
        expect(restano).toContain('€ 1.520,00');
        expect(nelSaldo).toContain('€ 1.760,00');
        expect(restano + nelSaldo).toContain('Saldo del 2027, Ordinaria 2026');
        // Il vecchio calcolo della pagina (conguaglio + non pagate) avrebbe scritto un'altra cifra.
        expect(nelSaldo).not.toContain('€ 2.640,00');
    });

    test('un credito che resta su una rata si legge sotto le due schede, prima della scelta', async () => {
        monta({ rate_non_pagate: { ...PROPS.rate_non_pagate, crediti: 'Una di queste persone ha anche un credito su una rata del 2026: Bianchi, € 100,00 sulla rata 3.' } });
        await avanti().trigger('click');
        await avanti().trigger('click');
        expect(w!.get('[data-testid="crediti-che-restano"]').text()).toContain('Bianchi, € 100,00 sulla rata 3');
        w!.unmount();

        monta();
        await avanti().trigger('click');
        await avanti().trigger('click');
        expect(w!.find('[data-testid="crediti-che-restano"]').exists()).toBe(false);
    });

    test('la rata non pagata di un inquilino: la scheda «Vanno nel saldo», e solo quella, dice in quale saldo va', async () => {
        const frase = 'Verdi è l\'inquilino: i suoi € 150,00 vanno nel saldo di Neri, il proprietario.';
        monta({ rate_non_pagate: { ...PROPS.rate_non_pagate, esempio: null, inquilini: [frase] } });
        await avanti().trigger('click');
        await avanti().trigger('click');
        expect(w!.get('[data-scelta="nel_saldo"]').text()).toContain(frase);
        expect(w!.get('[data-scelta="restano"]').text()).not.toContain('Verdi');
        w!.unmount();

        monta();
        await avanti().trigger('click');
        await avanti().trigger('click');
        expect(w!.find('[data-testid="rate-dell-inquilino"]').exists()).toBe(false);
    });

    test('senza esempio la pagina scrive le frasi generiche e nessuna tabella', async () => {
        monta({ rate_non_pagate: { ...PROPS.rate_non_pagate, esempio: null } });
        await avanti().trigger('click');
        await avanti().trigger('click');
        expect(w!.find('[data-testid="prima-e-dopo-restano"]').exists()).toBe(false);
        expect(w!.get('[data-testid="esempio-delle-rate"]').text()).toContain('Le rate non pagate si pagano dove sono');
    });
});

describe('«Chi sono» nel passo «Rate non pagate»', () => {
    const CHI = [
        { anagrafica_id: 3, nome: 'Rossi', unita: ['Interno 1'], totale: 27000, href: '/admin/gestionale/12/anagrafiche/3/estratto-conto',
            rate: [{ gestione: 'Ordinaria 2025', numero: 4, scadenza: '2025-12-05', residuo: 27000 }] },
        { anagrafica_id: 5, nome: 'Galli', unita: ['Interno 3'], totale: 5000, href: '/admin/gestionale/12/anagrafiche/5/estratto-conto',
            rate: [{ gestione: 'Ordinaria 2025', numero: 3, scadenza: '2025-09-05', residuo: 2000 }, { gestione: 'Tetto 2025', numero: 1, scadenza: '2025-04-01', residuo: 3000 }] },
    ];
    const conChi = () => ({ rate_non_pagate: { ...PROPS.rate_non_pagate, totale: 32000, frase: 'Ci sono rate emesse e non pagate per € 320,00.', chi: CHI } });
    const alPassoRate = async () => { await avanti().trigger('click'); await avanti().trigger('click'); };

    test('il collegamento accanto alla frase apre il cassetto con titolo, sottotitolo e una riga per persona, la più alta per prima', async () => {
        monta(conChi());
        await alPassoRate();
        await w!.get('[data-azione="chi-sono"]').trigger('click');
        await nextTick();
        const cassetto = document.body.querySelector('[data-testid="cassetto-chi-sono"]')!;

        expect(cassetto).not.toBeNull();
        expect(cassetto.closest('[data-testid="cassetto-dell-approvazione"]')!.querySelector('[data-testid="titolo-del-cassetto"]')!.textContent).toBe('Chi ha rate non pagate del 2026');
        expect(document.body.querySelector('[data-testid="sottotitolo-del-cassetto"]')!.textContent).toBe('2 persone, € 320,00');
        const persone = [...cassetto.querySelectorAll('[data-persona]')];
        expect(persone.map((p) => p.getAttribute('data-persona'))).toEqual(['3', '5']);
        expect(persone[0].textContent).toContain('Rossi, Interno 1');
        expect(persone[0].textContent).toContain('Ordinaria 2025, rata 4, scade il 05/12/2025');
        expect(persone[0].textContent).toContain('€ 270,00');
        expect(persone[0].querySelector('[data-azione="estratto-conto"]')!.getAttribute('href')).toBe('/admin/gestionale/12/anagrafiche/3/estratto-conto');
        expect(persone[1].querySelectorAll('[data-testid="rata-non-pagata"]')).toHaveLength(2);
        expect(persone[1].querySelector('[data-testid="totale-della-persona"]')!.textContent).toBe('€ 50,00');
    });

    test('senza persone da elencare il collegamento non c\'è', async () => {
        monta();
        await alPassoRate();

        expect(w!.find('[data-azione="chi-sono"]').exists()).toBe(false);
    });
});

describe('La conferma dice solo ciò che è scelto', () => {
    const CON = { ...CONFERMA, rate_non_pagate: undefined };
    const PASSI_FINO_A_CONFERMA = [PASSI[0], PASSI[3]];
    const PER_GESTIONE = [
        { gestione_id: 1, nome: 'Contabilità generale', dove: null, conguaglio: -26000, non_pagate: 27000, mai_emesse: null, totale: 1000 },
        { gestione_id: 2, nome: 'Tetto 2025', dove: 'sull\'ordinaria «Contabilità generale»', conguaglio: 24000, non_pagate: null, mai_emesse: 300000, totale: 324000 },
    ];

    async function allaConferma(conferma: Record<string, unknown>, altre: Record<string, unknown> = {}) {
        monta({ passi: PASSI_FINO_A_CONFERMA, rate_non_pagate: null, conferma: { ...CON, ...conferma }, ...altre });
        await avanti().trigger('click');
    }

    test('il risultato dell\'anno è una tessera sola, con le gestioni dentro e il meno davanti all\'euro', async () => {
        await allaConferma({ risultato: [{ importo: -30000, gestione: 'Ordinaria', frase: 'Ordinaria: registrazioni cambiate dopo la versione approvata − € 300,00' },
            { importo: 2000, gestione: 'Tetto', frase: 'Tetto: senza una causa' }] });
        const tessere = w!.findAll('[data-testid="risultato"]');

        expect(tessere).toHaveLength(1);
        expect(tessere[0].text()).toBe('Sui «Riporti da esercizi precedenti»+ € 0,00senza una persona: Ordinaria: registrazioni cambiate dopo la versione approvata − € 300,00; Tetto: senza una causa'.replace('+ € 0,00', '− € 280,00'));
    });

    test('le tre tessere: il 2026 da terminato ad approvato, il conguaglio con le persone, e il conguaglio nel nuovo anno', async () => {
        await allaConferma({});
        const t = w!.get('[data-testid="tessere-della-conferma"]').text();

        expect(w!.get('[data-testid="tessera-dell-esercizio"]').text()).toBe('Il 2026Terminato→ApprovatoIl 2026 non si scrive più, salvo «Rifai le scelte» e «Annulla».');
        expect(t).toContain('Il conguaglio nel 2027');
        expect(t).toContain('per 2 persone, nei saldi iniziali');
    });

    test('con scelte che mancano un riquadro solo le elenca, ognuna con «Vai» che porta al suo passo, e le cifre non si dicono', async () => {
        await allaConferma({ mancano: [
            { chiave: 'inquilini', frase: 'Scegli.', quali: [], passo: 'decidere', breve: 'A chi si chiede la parte di Giuseppe Verdi, Int. 3' },
            { chiave: 'rate_non_pagate', frase: 'Scegli.', quali: [], passo: 'rate', breve: 'Le rate non pagate: restano o vanno nel saldo' },
        ], si_puo: false }, { passi: [PASSI[0], PASSI[2], PASSI[3]], rate_non_pagate: PROPS.rate_non_pagate });
        await avanti().trigger('click');
        await w!.get('[data-scelta="restano"] input').setValue(true);
        await avanti().trigger('click');
        const riquadro = w!.get('[data-testid="scelte-che-mancano"]');

        expect(riquadro.text()).toContain('Mancano 2 scelte prima di approvare');
        expect(riquadro.findAll('[data-manca]').map((r) => r.text())).toEqual(['A chi si chiede la parte di Giuseppe Verdi, Int. 3Vai', 'Le rate non pagate: restano o vanno nel saldo' + 'Vai']);
        expect(w!.find('[data-testid="riporto"]').exists()).toBe(false);
        expect(w!.find('[data-testid="tessere-della-conferma"]').exists()).toBe(false);

        await riquadro.findAll('[data-azione="vai"]')[1].trigger('click');
        expect(w!.find('[data-testid="passo-rate"]').exists()).toBe(true);
    });

    test('la composizione del conguaglio ha una colonna per gestione e «Insieme»; la gestione finita dice dove va', async () => {
        await allaConferma({ riporto: { totale: 325000, conguaglio: -2000, non_pagate: 27000, mai_emesse: 300000, persone: 4, per_gestione: PER_GESTIONE } },
            { delibera: { ...PROPS.delibera, versione: { ...PROPS.delibera.versione, verbale: '1/2026' } } });
        const tabella = w!.get('[data-testid="composizione-del-conguaglio"]');

        expect(tabella.findAll('thead th').map((x) => x.text())).toEqual(['', 'Contabilità generale', '«Tetto 2025», sull\'ordinaria', 'Insieme']);
        expect(tabella.get('[data-riga="conguaglio"]').text()).toBe('Il conguaglio approvato · verbale 1/2026− € 260,00€ 240,00− € 20,00');
        expect(tabella.get('[data-riga="non_pagate"]').text()).toBe('Le rate non pagate · nel saldo€ 270,00—€ 270,00');
        expect(tabella.get('[data-riga="mai_emesse"]').text()).toBe('Le rate mai emesse · nel conguaglio—€ 3.000,00€ 3.000,00');
        expect(tabella.get('[data-riga="totale"]').text()).toBe('Nei saldi del 2027 · 4 persone€ 10,00€ 3.240,00€ 3.250,00');
    });

    test('«E poi»: gli inquilini con la loro frase, le righe fuori, il collegamento dei saldi senza piano con la freccia, e il blocco', async () => {
        await allaConferma({
            inquilini: [{ nome: 'Giuseppe Verdi', unita: 'Int. 3', frase: '€ 50,00 nel suo saldo; € 40,00 nel saldo di Paola Galli, che se li fa rimborsare.' }],
            rate_degli_inquilini: [{ nome: 'Verdi', frase: 'È l\'inquilino: € 150,00 di rate non pagate vanno nel saldo di Neri, il proprietario.' }],
            fuori: [{ nome: 'Rossi', unita: 'Interno 2', spesa: 10000, frase: 'Non ha una cifra.' }],
            in_corso: [{ gestione_id: 3, nome: 'Stagione' }],
            senza_piano: [{ gestione_id: 1, nome: 'Ordinaria', perche: 'stagione', importo: 10000, persone: 2, href: '/piano?origine=saldi' }],
        });

        expect(w!.get('[data-testid="inquilino-della-conferma"]').text()).toBe('Giuseppe Verdi€ 50,00 nel suo saldo; € 40,00 nel saldo di Paola Galli, che se li fa rimborsare.');
        expect(w!.get('[data-testid="rate-dell-inquilino-nella-conferma"]').text()).toBe('VerdiÈ l\'inquilino: € 150,00 di rate non pagate vanno nel saldo di Neri, il proprietario.');
        expect(w!.get('[data-testid="riga-fuori"]').text()).toContain('Rossi, Interno 2, spesa € 100,00. Non ha una cifra.');
        expect(w!.get('[data-testid="stagione-in-corso"]').text()).toContain('La gestione «Stagione» è in corso');
        expect(w!.get('[data-testid="senza-piano"] a').text()).toBe('Rendi incassabili questi saldi');
        expect(w!.get('[data-testid="blocco"]').text()).toContain('Il blocco');
        expect(w!.find('[data-testid="saldo-dell-unita"]').exists()).toBe(false);
    });

    test('«E poi»: il saldo scritto a mano per tutta l\'unità è un avviso con la strada per guardarlo, e il pulsante resta acceso', async () => {
        const frase = 'Nel 2027 c\'è già un saldo di € 98,03 scritto a mano per tutta l\'unità Int. 1.';
        await allaConferma({ dell_unita: [{ saldo_id: 7, frase, href: '/saldi' }] });

        const avviso = w!.get('[data-testid="saldo-dell-unita"]');
        expect(avviso.text()).toContain(frase);
        expect(avviso.get('a').attributes('href')).toBe('/saldi');
        expect(avviso.get('a').text()).toBe('Apri «Saldi iniziali»');
    });

    test('«E poi»: il saldo scritto a mano di chi ha il conguaglio a zero è un avviso, e il pulsante resta acceso', async () => {
        const frase = 'Ada, Int. 1, ha già nel 2027 un saldo scritto a mano di € 98,03, e il suo conguaglio del 2026 è € 0,00.';
        await allaConferma({ senza_conguaglio: [{ saldo_id: 9, frase, href: '/saldi' }] });

        const avviso = w!.get('[data-testid="saldo-senza-conguaglio"]');
        expect(avviso.text()).toContain(frase);
        expect(avviso.get('a').text()).toBe('Apri «Saldi iniziali»');
        expect(w!.find('[data-testid="saldo-dell-unita"]').exists()).toBe(false);
        expect(w!.get('[data-azione="avanti"]').attributes('disabled')).toBeUndefined();
    });

    test('«E poi» dice che cosa fa il clic dell\'accordo di rientro e del saldo scritto a mano, con la loro frase', async () => {
        await allaConferma({
            accordi_e_saldi: [
                { chi: 'Mario Rossi', frase: 'L\'accordo di rientro del 20/01/2026 si chiude: i suoi € 100,00 vanno nel saldo del 2026.' },
                { chi: 'Anna Bianchi, Int. 2', frase: 'Il saldo scritto a mano, − € 50,00 («Acconto»), si toglie: resta il riporto.' },
            ],
        });

        const righe = w!.findAll('[data-testid="accordo-o-saldo-della-conferma"]');
        expect(righe.map((r) => r.text())).toEqual([
            'Mario RossiL\'accordo di rientro del 20/01/2026 si chiude: i suoi € 100,00 vanno nel saldo del 2026.',
            'Anna Bianchi, Int. 2Il saldo scritto a mano, − € 50,00 («Acconto»), si toglie: resta il riporto.',
        ]);
    });

    test('con il riparto rinviato la tessera dice «resta una proposta» e non promette il riporto', async () => {
        await allaConferma({ rinviato: true, riporto: null, proposta: { totale: 40000, persone: 2 } });

        expect(w!.get('[data-testid="riporto-rinviato"]').text()).toContain('resta una proposta');
        expect(w!.find('[data-testid="riporto"]').exists()).toBe(false);
    });

    test('una cifra negativa si scrive con il meno davanti all\'euro', async () => {
        await allaConferma({ riporto: { totale: -7800, conguaglio: -7800, non_pagate: 0, mai_emesse: 0, persone: 1 } });

        expect(w!.get('[data-testid="riporto"]').text()).toContain('− € 78,00');
        expect(w!.get('[data-testid="riporto"]').text()).not.toContain('€ -');
    });
});

describe('La delibera: le cifre negative', () => {
    test('«Dall\'approvazione a oggi» scrive − € 78,00 e non € -78,00', () => {
        monta({ delibera: { ...PROPS.delibera, confronto: { cambiato: true, frase: 'È cambiato.', persone_cambiate: 1, scritture: [],
            persone: [{ nome: 'Rossi', unita: 'Interno 1', gestione: 'Ordinaria', prima: 12000, oggi: -7800, saldo_prima: 0, saldo_oggi: 0 }] } } });
        const riga = w!.get('[data-testid="persone-cambiate"] tbody').text();

        expect(riga).toContain('− € 78,00');
        expect(riga).not.toContain('€ -');
    });
});

describe('Conferma e clic', () => {
    async function allaConferma() {
        monta();
        for (let i = 0; i < 3; i++) {
            if (i === 2) await w!.get('[data-scelta="nel_saldo"] input').setValue(true);
            await avanti().trigger('click');
        }
    }

    test('la conferma dice il riporto e arrivandoci rilegge solo `conferma` e `passi`, senza perdere il punto', async () => {
        await allaConferma();

        expect(w!.get('[data-testid="riporto"]').text()).toContain('€ 400,00');
        expect(chiamate.get.at(-1)?.opzioni).toMatchObject({ only: ['conferma', 'passi', 'rate_non_pagate'], preserveState: true, preserveScroll: true });
        expect(JSON.parse((chiamate.get.at(-1)!.dati as { scelte: string }).scelte)).toMatchObject({ rate_non_pagate: 'nel_saldo' });
        expect(avanti().text()).toContain('Approva il 2026');
    });

    test('il clic manda le scelte; un rifiuto riapre il passo dove si risolve', async () => {
        await allaConferma();
        await avanti().trigger('click');
        const p = chiamate.post.at(-1)!;

        expect(p.url).toBe('/admin/gestionale/12/esercizi/5/approva');
        expect(p.dati).toEqual({ scelte: { rate_non_pagate: 'nel_saldo' } });
        p.opzioni.onError({ rifiuto: 'Ci sono fondi da riallineare.', passo_del_rifiuto: 'rate' });
        await nextTick();

        expect(w!.find('[data-testid="passo-rate"]').exists()).toBe(true);
    });

    test('senza le scelte la conferma è spenta e dice che cosa manca; con un rifiuto lo scrive', async () => {
        errori.valore = { rifiuto: 'Il riparto non è deciso.' };
        monta({ conferma: { ...CONFERMA, si_puo: false, mancano: [{ chiave: 'riparto', frase: 'Scegli il riparto.', quali: [] }] }, passi: [PASSI[3]] });

        expect((avanti().element as HTMLButtonElement).disabled).toBe(true);
        expect(w!.get('[data-testid="scelte-che-mancano"]').text()).toContain('Scegli il riparto.');
        expect(w!.get('[data-testid="rifiuto"]').text()).toBe('Il riparto non è deciso.');
    });

    test('con il conguaglio che resta una proposta, la conferma lo dice e non promette il riporto; i saldi fuori da un piano hanno il collegamento', () => {
        monta({ passi: [PASSI[3]], conferma: { ...CONFERMA, rinviato: true, riporto: null, proposta: { totale: 40000, persone: 2 },
            senza_piano: [{ gestione_id: 1, nome: 'Ordinaria', perche: 'stagione', importo: 10000, persone: 2, href: '/piano?origine=saldi' }] } });

        expect(w!.get('[data-testid="riporto-rinviato"]').text()).toContain('si riporta quando il riparto è approvato');
        expect(w!.find('[data-testid="riporto"]').exists()).toBe(false);
        expect(w!.get('[data-testid="senza-piano"]').text()).toContain('Rendi incassabili questi saldi');
    });
});

describe('le unità della stessa persona (Coda 1057)', () => {
    const PASSI_CON_CARTE = [PASSI[0], PASSI[1], { chiave: 'decidere', nome: 'Da decidere', sotto: 'sotto decidere' }, PASSI[2], PASSI[3]];
    const ROSSI = {
        anagrafica_id: 21, nome: 'Mario Rossi', ruolo: 'proprietario', riassunto: 'Ordinaria · Box 3 − € 60,00 · Appartamento 2 € 200,00 · Cantina 5 € 100,00',
        righe: [
            { chiave: '1|3|1', immobile_id: 3, unita: 'Box 3', gestione_id: 1, gestione: 'Ordinaria', importo: -6000, finita: false },
            { chiave: '1|2|1', immobile_id: 2, unita: 'Appartamento 2', gestione_id: 1, gestione: 'Ordinaria', importo: 20000, finita: false },
            { chiave: '1|5|1', immobile_id: 5, unita: 'Cantina 5', gestione_id: 1, gestione: 'Ordinaria', importo: 10000, finita: false },
        ],
        una_gestione: true, ha_stessa: true, ha_fra: false, casella: null, frase_1135: null,
        proposte: {
            unita: { testo: 'Nel 2027: … Come oggi.' },
            compensa: { importi: { '1|2|1': 4000, '1|5|1': 2000 }, dopo: {}, campi: true, gruppi: [{ chiavi: ['1|2|1', '1|5|1'], totale: 6000, campi: true, frase: 'Le cifre devono fare € 60,00, il credito del Box 3.' }], testo: 'in proporzione' },
            anche_fra_gestioni: null,
        },
        scelta: 'compensa', importi: { '1|2|1': 5000, '1|5|1': 2000 }, come_scritto: false, testo: 'La divisione del credito di Mario Rossi non torna: € 70,00 su € 60,00. Correggi le cifre nella carta.',
        errore: 'La divisione del credito di Mario Rossi non torna: € 70,00 su € 60,00. Correggi le cifre nella carta.', conferma: null,
    };
    const CARTA = { chiave: 'compensa', da_scegliere: true, facoltativa: true, titolo: 'Persone con un credito e un debito', frase: 'x', caso: 'Mario Rossi ha un credito e un debito.', tutti: null, con_tutti: false, persone: [ROSSI], non_compaiono: null };
    const conLaCarta = () => monta({ passi: PASSI_CON_CARTE, decidere: { carte: [CARTA], da_scegliere: 1, indirizzo_emissione: '/piani' } });

    test('una divisione che non torna spegne «Avanti», e la frase in fondo dice di chi', async () => {
        conLaCarta();
        await avanti().trigger('click');
        await avanti().trigger('click');

        expect(w!.get('[data-testid="passo-decidere"]').exists()).toBe(true);
        expect((avanti().element as HTMLButtonElement).disabled).toBe(true);
        expect(frase()).toBe('«Avanti» è spento: la divisione del credito di Mario Rossi non torna');

        await w!.get('[data-persona="21"] [data-scelta="unita"] input').trigger('change');
        expect((avanti().element as HTMLButtonElement).disabled).toBe(false);
        expect(frase()).toBe('sotto decidere');
    });

    test('cambiare la scelta rilegge il passo «Da decidere» dopo un attimo, con le scelte di adesso', async () => {
        vi.useFakeTimers();
        try {
            conLaCarta();
            await avanti().trigger('click');
            await avanti().trigger('click');
            chiamate.get = [];
            await w!.get('[data-persona="21"] [data-scelta="unita"] input').trigger('change');
            expect(chiamate.get).toHaveLength(0);

            vi.advanceTimersByTime(400);
            expect(chiamate.get).toHaveLength(1);
            expect(chiamate.get[0].opzioni).toMatchObject({ only: ['decidere', 'passi'], preserveState: true, preserveScroll: true });
            expect(JSON.parse((chiamate.get[0].dati as { scelte: string }).scelte)).not.toHaveProperty('compensa');
        } finally {
            vi.useRealTimers();
        }
    });

    test('chi resta «Per unità» ha una riga in «E poi», con «Vai» che torna a «Da decidere»', async () => {
        const PER_UNITA = { ...ROSSI, scelta: 'unita', importi: null, testo: 'Nel 2027: … Come oggi.', errore: null };
        monta({ passi: [PASSI_CON_CARTE[2], PASSI[3]], rate_non_pagate: null, decidere: { carte: [{ ...CARTA, da_scegliere: false, persone: [PER_UNITA] }], da_scegliere: 0, indirizzo_emissione: '/piani' },
            conferma: { ...CONFERMA, rate_non_pagate: undefined, compensa_per_unita: 'Mario Rossi ha un credito e un debito: ogni unità tiene il suo saldo. Il credito può pagare il debito, con una scelta in «Da decidere».' } });
        await avanti().trigger('click');
        const riga = w!.get('[data-testid="compensa-per-unita"]');

        expect(riga.text()).toBe('Credito e debitoMario Rossi ha un credito e un debito: ogni unità tiene il suo saldo. Il credito può pagare il debito, con una scelta in «Da decidere». Vai');
        await riga.get('[data-azione="vai"]').trigger('click');
        expect(w!.find('[data-testid="passo-decidere"]').exists()).toBe(true);
    });

    test('le cifre scritte per righe che non ci sono più (la gestione di arrivo cambiata) tornano la proposta, come sul server', async () => {
        conLaCarta();
        const stato = () => JSON.parse(JSON.stringify((w!.vm as unknown as { $: { setupState: { scelte: { compensa: unknown } } } }).$.setupState.scelte.compensa));
        expect(stato()).toEqual({ 21: { scelta: 'compensa', importi: { '1|2|1': '50,00', '1|5|1': '20,00' } } });

        // La rilettura con le stesse righe non tocca le cifre; con le righe nella gestione 2 sì.
        await w!.setProps({ decidere: { carte: [{ ...CARTA, persone: [{ ...ROSSI }] }], da_scegliere: 1, indirizzo_emissione: '/piani' } });
        expect(stato()[21].importi).toEqual({ '1|2|1': '50,00', '1|5|1': '20,00' });
        const altrove = { ...ROSSI, righe: ROSSI.righe.map((r) => ({ ...r, chiave: r.chiave.replace(/^1\|/, '2|'), gestione_id: 2 })), scelta: 'compensa', importi: null, errore: null, come_scritto: false,
            proposte: { ...ROSSI.proposte, compensa: { ...ROSSI.proposte.compensa, importi: { '2|2|1': 4000, '2|5|1': 2000 }, gruppi: [{ ...ROSSI.proposte.compensa.gruppi[0], chiavi: ['2|2|1', '2|5|1'] }] } } };
        await w!.setProps({ decidere: { carte: [{ ...CARTA, da_scegliere: false, persone: [altrove] }], da_scegliere: 0, indirizzo_emissione: '/piani' } });
        expect(stato()).toEqual({ 21: { scelta: 'compensa', importi: null } });
    });

    test('il clic manda le cifre scritte in euro, come si scrivono', async () => {
        conLaCarta();
        await avanti().trigger('click');
        await avanti().trigger('click');
        expect((avanti().element as HTMLButtonElement).disabled).toBe(true);
        // Le cifre lette dal server tornano nei campi in euro: «50,00» e «20,00».
        expect(JSON.parse(JSON.stringify((w!.vm as unknown as { $: { setupState: { scelte: { compensa: unknown } } } }).$.setupState.scelte.compensa))).toEqual({ 21: { scelta: 'compensa', importi: { '1|2|1': '50,00', '1|5|1': '20,00' } } });
    });
});
