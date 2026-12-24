// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il dettaglio di un incasso, sulla colonna «tipo» di ogni rata coperta (reperti S3 e S16 del rigiro della Fase 1-bis
 * della 1.11.0-beta.40).
 *
 * S3: la riga «Parte in più, sulla rata di …» era finita fra il `v-if` del contante e il suo `v-else`, e il `v-else` si
 * agganciava a lei: ogni rata pagata in contanti, in qualunque incasso, mostrava anche «Credito pregresso». Una
 * regressione su tutti gli incassi, nata da una riga aggiunta per la Coda 167.
 *
 * Con la decisione 538 le due etichette sono «Denaro versato» (era «Cash / Bonifico») e «Credito pregresso» (era «Credito Pregresso»): maiuscola solo a
 * inizio frase, niente parole inglesi. Le prove sono le stesse.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));

import IncassoRateShow from './IncassoRateShow.vue';

(globalThis as any).route = (name: string) => `/${name}`;

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: { template: '<div />' },
    Head: { template: '<span />' },
};

function apri(dettagli: any[], altro: Record<string, unknown> = {}) {
    return mount(IncassoRateShow, {
        props: {
            condominio: { data: { id: 28, nome: 'Condominio Demo' } },
            esercizio: { id: 1 },
            condomini: [],
            incasso: { id: 7, numero_protocollo: 'INC-2026-00007', stato: 'registrata', causale: 'Bonifico', data_competenza: '2026-10-01', updated_at: '2026-10-01T10:00:00Z' },
            incassoFormatted: {
                dettagli_rate: dettagli,
                pagante: { principale: 'Ugo Venditore', altri_count: 0, lista_completa: 'Ugo Venditore', ruolo: 'Proprietario', versato_da: 'Elsa Acquirente' },
                cassa_nome: 'Banca', cassa_tipo_label: 'Conto corrente', importo_totale_formatted: '€ 350,00', gestione_nome: 'Ordinaria',
            },
            utenteCreatore: 'Admin',
            utenteStornatore: null,
            ...altro,
        },
        global: { stubs, mocks: { route: (name: string) => `/${name}` } },
    });
}

/** La cella «tipo» (la quarta) della riga della rata n. */
function cellaTipo(wrapper: any, numero: number) {
    const riga = wrapper.findAll('tbody tr').find((tr: any) => tr.text().includes(`Rata ${numero}`));
    if (!riga) throw new Error(`La rata ${numero} non è in tabella.`);
    return riga.findAll('td')[3].text();
}

describe('la colonna del tipo, nel dettaglio di un incasso', () => {
    const rate = [
        { numero: 3, scadenza: '31/03/2026', immobile: 'Interno 3', importo_formatted: '€ 300,00', tipo: 'contanti', credito_di: null },
        { numero: 5, scadenza: '31/05/2026', immobile: 'Interno 3', importo_formatted: '€ 50,00', tipo: 'contanti', credito_di: 'Elsa Acquirente' },
        { numero: 1, scadenza: '31/01/2026', immobile: 'Interno 3', importo_formatted: '€ 100,00', tipo: 'credito', credito_di: null },
    ];

    test('una rata pagata in contanti non dice «Credito pregresso» (S3)', () => {
        const testo = cellaTipo(apri(rate), 3);

        expect(testo).toContain('Denaro versato');
        expect(testo).not.toContain('Credito pregresso');
    });

    test('la rata della parte in più dice su quale rata va, e non che è un credito pregresso (S3, S16)', () => {
        const testo = cellaTipo(apri(rate), 5);

        expect(testo).toContain('Denaro versato');
        expect(testo).toContain('Parte in più, sulla rata di Elsa Acquirente');
        expect(testo).not.toContain('Credito pregresso');
    });

    test('una rata coperta col credito resta «Credito pregresso»', () => {
        const testo = cellaTipo(apri(rate), 1);

        expect(testo).toContain('Credito pregresso');
        expect(testo).not.toContain('Denaro versato');
    });
});

describe('un invio della ricevuta in coda da più di un\'ora', () => {
    const emissioni = [{ id: 4, canale: 'email', stato: 'in_coda', quando: '2026-10-01 10:00', destinatario: 'ugo@x.it', errore: null, tipo_indirizzo: 'email',
        in_coda_da_tempo: true, manda_a: 'ugo@x.it', ferma: null }];
    const avviso = (email_subito: boolean) => apri([], { emissioni, email_subito }).get('[data-testid="emissione-in-coda"]').text().replace(/\s+/g, ' ');

    test('con una coda vera guarda il pianificatore', () => {
        expect(avviso(false)).toContain('In coda da più di un\'ora. Di solito vuol dire che il pianificatore non gira');
    });

    test('quando le email partono mentre la pagina aspetta non nomina il pianificatore', () => {
        expect(avviso(true)).toContain('In coda da più di un\'ora. Questa installazione manda le email mentre la pagina aspetta');
        expect(avviso(true)).not.toContain('pianificatore');
    });
});

describe('l\'incasso stornato in un anno approvato o bloccato (1.13.0-beta.2, A5, K85)', () => {
    // L'incasso resta «registrata» (decisione 1081): lo stornato lo dice il server, con la rettifica figlia.
    const storno = { stornato_il: '2027-01-15', vale_dal: '2027-01-01', protocollo: 'RET-2027-00001', natura: 'errore_registrazione', natura_testo: 'Registrazione sbagliata' };
    const emissioni = [{ id: 4, canale: 'email', stato: 'non_partita', quando: '2026-10-01 10:00', destinatario: 'ugo@x.it', errore: 'rifiutata', tipo_indirizzo: 'email',
        in_coda_da_tempo: false, manda_a: 'ugo@x.it', ferma: null }];

    test('con «stornato» la pagina mostra il riquadro dello storno e non offre «Riprova» né «Invia di nuovo», come per l\'annullata', () => {
        const w = apri([], { stornato: true, storno, emissioni, da_riprovare: 1 });
        expect(w.find('[data-testid="riquadro-storno"]').exists()).toBe(true);
        expect(w.text()).toContain('Incasso stornato');
        expect(w.text()).not.toContain('Riprova');
        expect(w.text()).not.toContain('Invia di nuovo');
    });

    test('senza «stornato» lo stesso incasso «registrata» resta un incasso vivo', () => {
        const w = apri([], { stornato: false, storno: null, emissioni, da_riprovare: 1 });
        expect(w.find('[data-testid="riquadro-storno"]').exists()).toBe(false);
    });
});

describe('un incasso su due gestioni, nel dettaglio', () => {
    const rata = (rata_id: number, gestione: string, importo: string) => ({ rata_id, numero: 1, gestione, scadenza: '30/11/2026', immobile: 'Int. 1', importo_formatted: importo, tipo: 'contanti', credito_di: null });

    test('la riga «Gestioni» dice quanto va a ognuna, e ogni rata dice la sua', () => {
        const w = apri([rata(91, 'Ordinaria', '€ 120,00'), rata(95, 'Tetto', '€ 80,00')], { gestioni: [{ id: 4, nome: 'Ordinaria', importo: 12000 }, { id: 7, nome: 'Tetto', importo: 8000 }] });

        const riga = w.find('[data-testid="gestioni"]').text().replace(/\s+/g, ' ');
        expect(riga).toContain('Ordinaria € 120,00');
        expect(riga).toContain('Tetto € 80,00');
        const celle = w.findAll('tbody tr').map((tr: any) => tr.findAll('td')[0].findAll('div').map((d: any) => d.text()));
        expect(celle).toEqual([['Rata 1', 'Ordinaria'], ['Rata 1', 'Tetto']]);
    });

    test('con una gestione sola la dice in una riga, e le rate restano come prima', () => {
        const w = apri([rata(91, 'Ordinaria', '€ 120,00')], { gestioni: null });

        expect(w.find('[data-testid="gestioni"]').text()).toContain('Ordinaria');
        expect(w.findAll('tbody tr')[0].findAll('td')[0].text()).toBe('Rata 1');
    });

    test('con una gestione sola il server manda l\'elenco dei nomi vuoto e il nome a parte: la riga «Gestione» la dice lo stesso', () => {
        // Ciò che manda il server per un incasso di una gestione: nessun elenco del denaro, l'elenco dei nomi vuoto, il nome in `gestione_nome`.
        const dettagli = [rata(91, 'Ordinaria 2026', '€ 120,00')];
        const formattato = {
            dettagli_rate: dettagli, pagante: { principale: 'Mario Rossi', altri_count: 0, lista_completa: 'Mario Rossi', ruolo: 'Proprietario', versato_da: null },
            cassa_nome: 'Banca', cassa_tipo_label: 'Conto corrente', importo_totale_formatted: '€ 120,00', gestione_nome: 'Ordinaria 2026', gestioni_nomi: [],
        };
        const w = apri(dettagli, { gestioni: null, incassoFormatted: formattato });

        expect(w.find('[data-testid="gestioni"] dt').text()).toBe('Gestione');
        expect(w.find('[data-testid="gestioni"]').findAll('p').map((p: any) => p.text())).toEqual(['Ordinaria 2026']);
    });

    test('un incasso senza nessuna gestione non scrive una riga vuota', () => {
        const formattato = {
            dettagli_rate: [], pagante: { principale: 'Mario Rossi', altri_count: 0, lista_completa: 'Mario Rossi', ruolo: 'Proprietario', versato_da: null },
            cassa_nome: 'Banca', cassa_tipo_label: 'Conto corrente', importo_totale_formatted: '€ 120,00', gestione_nome: '', gestioni_nomi: [],
        };
        const w = apri([], { gestioni: null, incassoFormatted: formattato });

        expect(w.find('[data-testid="gestioni"] dt').text()).toBe('Gestione');
        expect(w.find('[data-testid="gestioni"]').findAll('p')).toHaveLength(0);
    });

    test('con la seconda gestione coperta dal credito dice tutte e due, e quale ha pagato il credito', () => {
        const dettagli = [rata(91, 'Ordinaria', '€ 100,00'), { ...rata(95, 'Tetto', '€ 300,00'), tipo: 'credito' }];
        const formattato = {
            dettagli_rate: dettagli, pagante: { principale: 'Mario Rossi', altri_count: 0, lista_completa: 'Mario Rossi', ruolo: 'Proprietario', versato_da: null },
            cassa_nome: 'Banca', cassa_tipo_label: 'Conto corrente', importo_totale_formatted: '€ 100,00', gestione_nome: 'Ordinaria, Tetto', gestioni_nomi: ['Ordinaria', 'Tetto'],
        };
        const righe = (w: any) => w.find('[data-testid="gestioni"]').findAll('p').map((p: any) => p.text());

        let w = apri(dettagli, { gestioni: [{ id: 4, nome: 'Ordinaria', importo: 10000 }], incassoFormatted: formattato });
        expect(w.find('[data-testid="gestioni"] dt').text()).toBe('Gestioni');
        expect(righe(w)).toEqual(['Ordinaria', 'Tetto, con il credito']);

        // Anche quando il denaro va alla gestione dell'intestazione, e il server non manda l'elenco.
        w = apri(dettagli, { gestioni: null, incassoFormatted: formattato });
        expect(righe(w)).toEqual(['Ordinaria', 'Tetto, con il credito']);
    });
});
