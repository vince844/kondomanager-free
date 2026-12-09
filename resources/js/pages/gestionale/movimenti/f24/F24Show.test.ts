// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La scheda di una delega F24 che appartiene a un esercizio diverso dal corrente (Coda 314).
 *
 * Lo scadenzario raccoglie le deleghe di tutti gli esercizi; dalla 1.13.0-beta.2 la scrittura del versamento sta nell'esercizio della sua
 * data (`ConfermaVersamentoF24Action`, e la scrittura di storno `StornaVersamentoF24Action`), non per forza in quello della delega.
 * La frase lo dice dove c'è ancora qualcosa da registrare, cioè su una delega in bozza o confermata (il versamento) e su una
 * versata (lo storno); su una stornata o annullata dice solo di che esercizio è.
 */

import { describe, expect, test, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';
import { router } from '@inertiajs/vue3';

vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const { reactive } = await import('vue');

    return {
        ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
        Head: { render: () => null },
        router: { visit: vi.fn(), post: vi.fn() },
        usePage: () => ({
            url: '/admin/gestionale/1/f24/7',
            props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } },
        }),
        useForm: (dati: Record<string, unknown>) => reactive({
            ...dati, errors: {}, processing: false, hasErrors: false, clearErrors: vi.fn(), reset: vi.fn(), post: vi.fn(),
        }),
    };
});

(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const F24Show = (await import('./F24Show.vue')).default;

function montaScheda(stato: string, esercizioNonCorrente: string | null, extra: { cfDelega?: string | null; cfContribuente?: string | null; avvisi?: string[]; origine?: string; scrittura?: number | null; avvisoAnnulla?: string | null } = {}) {
    return shallowMount(F24Show, {
        props: {
            condominio: { id: 1, nome: 'Condominio Test' } as any,
            condomini: [],
            delega: {
                id: 7,
                stato,
                origine: extra.origine ?? 'programma',
                scrittura_contabile_id: extra.scrittura ?? null,
                plafond: 'soglia_500_tre_finestre',
                data_scadenza: '2027-01-18',
                data_versamento: stato === 'versata' ? '2027-01-18' : null,
                denominazione_contribuente: 'Condominio Test',
                cf_contribuente: extra.cfDelega === undefined ? '80012345678' : extra.cfDelega,
                totale_debito: 24000,
                motivo_codice: null,
                note: null,
                righe: [{
                    id: 1, ordine: 1, codice_tributo: '1019', rateazione_mese_rif: '0012', anno_riferimento: '2026',
                    importo_debito: 24000, pagamenti: [],
                }],
            },
            banche: [],
            motivo_blocco_modifica: null,
            campi_mancanti: [],
            codice_fiscale_contribuente: extra.cfContribuente === undefined ? '80012345678' : extra.cfContribuente,
            esercizio_non_corrente: esercizioNonCorrente,
            avvisi_ritenute_gia_versate: extra.avvisi ?? [],
            avviso_annulla_segnatura: extra.avvisoAnnulla ?? null,
        },
        global: { renderStubDefaultSlot: true, mocks: { route: (nome: string) => `/${nome}` } },
    });
}

const testo = (w: ReturnType<typeof montaScheda>) => w.text().replace(/\s+/g, ' ');

describe('F24Show — la delega di un esercizio che non è il corrente', () => {
    test.each(['bozza', 'confermata'])(
        'Coda 314 — su una delega %s dice che la scrittura del versamento va nell\'esercizio della sua data',
        (stato) => {
            expect(testo(montaScheda(stato, 'Esercizio 2026'))).toContain(
                'Delega dell\'esercizio «Esercizio 2026», che non è quello corrente: la scrittura del versamento va nell\'esercizio della data del versamento, non per forza in questo.',
            );
        },
    );

    test('Coda 314 — su una delega versata dice che lo storno del versamento scrive nell\'esercizio della sua data, e non parla di un versamento da registrare', () => {
        const pagina = testo(montaScheda('versata', 'Esercizio 2026'));

        expect(pagina).toContain(
            'Delega dell\'esercizio «Esercizio 2026», che non è quello corrente: se ne storni il versamento, la scrittura di storno va nell\'esercizio della data dello storno, non per forza in questo.',
        );
        expect(pagina).not.toContain('la scrittura del versamento va');
    });

    test.each(['stornata', 'annullata'])(
        'Coda 314 — su una delega %s dice solo di che esercizio è: non c\'è più un versamento da registrare',
        (stato) => {
            const pagina = testo(montaScheda(stato, 'Esercizio 2026'));

            expect(pagina).toContain('Delega dell\'esercizio «Esercizio 2026», che non è quello corrente.');
            expect(pagina).not.toContain('va in quell\'esercizio');
        },
    );

    test('Coda 314 — su una delega dell\'esercizio corrente la frase non c\'è', () => {
        expect(testo(montaScheda('bozza', null))).not.toContain('che non è quello corrente');
    });
});

describe('F24Show — il codice fiscale del contribuente (Coda 754 (10))', () => {
    test('una bozza nata senza codice fiscale, con il condominio che lo ha preso dopo: nessun avviso, e il codice si legge nella scheda', () => {
        const pagina = testo(montaScheda('bozza', null, { cfDelega: null, cfContribuente: '80012345678' }));

        expect(pagina).not.toContain('Manca il codice fiscale del condominio');
        expect(pagina).toContain('80012345678');
    });

    test('senza codice fiscale né sulla delega né sul condominio l\'avviso manda all\'anagrafica e a ricaricare la pagina, non a «Aggiorna scadenze»', () => {
        const pagina = testo(montaScheda('bozza', null, { cfDelega: null, cfContribuente: null }));

        expect(pagina).toContain('Manca il codice fiscale del condominio');
        expect(pagina).toContain('Inseriscilo nell\'anagrafica del condominio e ricarica questa pagina');
        expect(pagina).not.toContain('premi «Aggiorna scadenze»');
    });
});

describe('F24Show — «Conferma la delega» e «Riporta in bozza» (Coda 754 (10), D6)', () => {
    test('in bozza c\'è «Conferma la delega» e non «Riporta in bozza»', () => {
        const pagina = testo(montaScheda('bozza', null));

        expect(pagina).toContain('Conferma la delega');
        expect(pagina).not.toContain('Riporta in bozza');
    });

    test('confermata c\'è «Riporta in bozza» e non «Conferma la delega»; il versamento resta possibile', () => {
        const pagina = testo(montaScheda('confermata', null));

        expect(pagina).toContain('Riporta in bozza');
        expect(pagina).not.toContain('Conferma la delega');
        expect(pagina).toContain('Registra versamento');
    });

    test.each(['versata', 'stornata', 'annullata'])('su una delega %s non ci sono né l\'uno né l\'altro', (stato) => {
        const pagina = testo(montaScheda(stato, null));

        expect(pagina).not.toContain('Conferma la delega');
        expect(pagina).not.toContain('Riporta in bozza');
    });

    test('il pulsante manda la richiesta alla rotta giusta, senza dati', async () => {
        const w = montaScheda('bozza', null);
        const pulsante = w.findAll('button, button-stub').find((b) => b.text().includes('Conferma la delega'));
        expect(pulsante).toBeTruthy();

        await pulsante!.trigger('click');
        expect(router.post).toHaveBeenCalledWith('/admin.gestionale.f24.conferma-delega', {}, expect.objectContaining({ preserveScroll: true }));

        const w2 = montaScheda('confermata', null);
        await w2.findAll('button, button-stub').find((b) => b.text().includes('Riporta in bozza'))!.trigger('click');
        expect(router.post).toHaveBeenCalledWith('/admin.gestionale.f24.riporta-in-bozza', {}, expect.objectContaining({ preserveScroll: true }));
    });
});

describe('F24Show — la ritenuta già versata con un\'altra delega (Coda 754 (10), decisione 704)', () => {
    const avviso = 'La ritenuta della fattura n. 12 di Edilnord è già stata versata con la delega del 16/12/2026 (il pagamento è stato poi stornato): non versarla di nuovo.';

    test.each(['bozza', 'confermata'])('su una delega %s con la ritenuta di una fattura già versata, la scheda lo dice con la frase intera', (stato) => {
        const pagina = testo(montaScheda(stato, null, { avvisi: [avviso] }));

        expect(pagina).toContain('Ritenuta già versata con un\'altra delega');
        expect(pagina).toContain(avviso);
    });

    test('senza avvisi il riquadro non c\'è', () => {
        expect(testo(montaScheda('bozza', null))).not.toContain('Ritenuta già versata con un\'altra delega');
    });
});

describe('F24Show — «Versata fuori dal programma»', () => {
    test('sulla bozza c\'è la riga sotto «Registra versamento», con la domanda e la frase della bozza approvata', () => {
        const pagina = testo(montaScheda('bozza', null));

        expect(pagina).toContain('Qualcuna l\'avevi già versata con un altro programma?');
        expect(pagina).toContain('La segni come versata senza rifare l\'F24: esce dallo scadenzario e non torna.');
        expect(pagina).toContain('Versata fuori dal programma');
    });

    test.each(['confermata', 'versata', 'stornata', 'annullata'])('su una delega %s la riga non c\'è', (stato) => {
        expect(testo(montaScheda(stato, null))).not.toContain('Qualcuna l\'avevi già versata con un altro programma?');
    });

    test('la delega versata fuori ha il badge e si torna indietro con «Annulla la segnatura»', () => {
        const w = montaScheda('versata', null, { origine: 'fuori', scrittura: null });
        const pagina = testo(w);

        expect(w.find('[data-testid="badge-fuori"]').text()).toBe('Fuori dal programma');
        expect(pagina).toContain('Annulla la segnatura');
        expect(pagina).toContain('Il programma non ha scritto niente: annullando la segnatura le ritenute tornano da versare.');
        expect(pagina).not.toContain('Delega versata: non è più modificabile');
    });

    test('con la scrittura del versamento, «Annulla la segnatura» dice che si storna anche il versamento', () => {
        expect(testo(montaScheda('versata', null, { origine: 'fuori', scrittura: 99 })))
            .toContain('Il versamento è registrato: annullando la segnatura si storna anche lui, e le ritenute tornano da versare.');
    });

    test('una delega del programma non ha il badge', () => {
        const w = montaScheda('versata', null);

        expect(w.find('[data-testid="badge-fuori"]').exists()).toBe(false);
        expect(testo(w)).toContain('Delega versata: non è più modificabile');
    });
});

describe('F24Show — «Registra versamento» si apre solo col clic', () => {
    test.each(['bozza', 'confermata'])('su una delega %s il modulo del versamento è chiuso finché non si preme il pulsante', async (stato) => {
        const w = montaScheda(stato, null);

        expect(testo(w)).toContain('Hai già versato questo F24?');
        expect(testo(w)).not.toContain('Data del versamento');

        const pulsante = w.findAll('button-stub').find((b) => b.text().includes('Registra versamento'));
        await pulsante!.trigger('click');

        expect(testo(w)).toContain('Data del versamento');
        expect(testo(w)).not.toContain('Hai già versato questo F24?');
        expect(testo(w)).not.toContain('Qualcuna l\'avevi già versata con un altro programma?');
    });
});

describe('F24Show — «Annulla la segnatura» su un esercizio chiuso o col rendiconto approvato', () => {
    const avviso = 'Il 16/07/2025 è nell\'esercizio «Esercizio 2025», che è chiuso: le stampe di quell\'esercizio rifatte da ora mostreranno la ritenuta da versare.';

    test('la conferma dice prima, in arancio, che le stampe di allora cambiano', async () => {
        const w = montaScheda('versata', null, { origine: 'fuori', scrittura: null, avvisoAnnulla: avviso });
        expect(testo(w)).not.toContain(avviso);

        await w.find('[data-testid="apri-storno"]').trigger('click');

        expect(w.find('[data-testid="avviso-annulla-segnatura"]').text().replace(/\s+/g, ' ')).toBe(avviso);
    });

    test('senza l\'avviso del server il riquadro non c\'è', async () => {
        const w = montaScheda('versata', null, { origine: 'fuori', scrittura: null });
        await w.find('[data-testid="apri-storno"]').trigger('click');

        expect(w.find('[data-testid="avviso-annulla-segnatura"]').exists()).toBe(false);
    });
});

describe('F24Show — il rifiuto «apri il 2027» (decisione 1125) arriva sotto la sua chiave, nel riquadro comune con il pulsante', () => {
    const frase = 'Il 04/01/2027 non cade in nessun esercizio: il 2026 è finito il 31/12/2026. Apri il 2027 e registra di nuovo.';
    const volte = (w: ReturnType<typeof montaScheda>) => testo(w).split(frase).length - 1;
    // La scheda si monta in superficie: il riquadro comune è un segnaposto, e la frase si legge nella sua prop. Nessun'altra riga della pagina la scrive.
    // In testa alla pagina c'è anche il riquadro del ritorno dopo l'apertura, senza errore: quello del rifiuto è nel modulo, con `solo-rifiuto`.
    const nelRiquadro = (w: ReturnType<typeof montaScheda>) => w.findAllComponents({ name: 'RifiutoEsercizioDaAprire' }).find((r) => r.props('soloRifiuto'))!;
    const delRitorno = (w: ReturnType<typeof montaScheda>) => w.findAllComponents({ name: 'RifiutoEsercizioDaAprire' }).filter((r) => !r.props('soloRifiuto'));

    test('il versamento con una data oltre l\'esercizio in corso: la frase nel riquadro, e solo lì', async () => {
        const w = montaScheda('confermata', null);
        (w.vm as any).mostraVersamento = true;
        (w.vm as any).formVersamento.errors = { esercizio_da_aprire: frase };
        await w.vm.$nextTick();

        expect(volte(w)).toBe(0);
        expect(nelRiquadro(w).props('errore')).toBe(frase);
    });

    test('lo storno del versamento con una data oltre l\'esercizio in corso: la frase nel riquadro, e solo lì', async () => {
        const w = montaScheda('versata', null, { scrittura: 12 });
        await w.find('[data-testid="apri-storno"]').trigger('click');
        (w.vm as any).formStorno.errors = { esercizio_da_aprire: frase };
        await w.vm.$nextTick();

        expect(volte(w)).toBe(0);
        expect(nelRiquadro(w).props('errore')).toBe(frase);
    });

    test('in testa alla pagina un riquadro solo, senza errore: dice il ritorno dopo l\'apertura', () => {
        const w = montaScheda('confermata', null);
        expect(delRitorno(w)).toHaveLength(1);
        expect(delRitorno(w)[0].props('errore') ?? null).toBeNull();
    });
});
