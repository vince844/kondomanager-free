// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La situazione patrimoniale alla data: le fatture aperte stanno nella pagina, per l'esercizio aperto e per quello finito, con la riga «fatture
 * aperte + differenza = debiti verso fornitori» e i nomi della differenza; sotto l'Erario le ritenute delle fatture non pagate; dentro i crediti le
 * spese anticipate per singole unità; un blocco per gestione con il totale del condominio. Ogni numero arriva dal server: la pagina non somma.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { get: vi.fn(), reload: vi.fn() },
    usePage: () => ({ props: {} }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generateRoute: (nome: string) => nome,
        generatePath: (p: string, parametri: Record<string, unknown> = {}) => `/${Object.entries(parametri).reduce((s, [k, v]) => s.replace(`:${k}`, String(v)), p)}`,
    }),
}));

const Pagina = (await import('./Show.vue')).default;

const fattura = (extra: Record<string, unknown>) => ({ id: 1, fornitore: 'Pulizie Srl', numero: 'FT-1', data: '2026-04-10', scadenza: '2026-04-10', residuo: 50000, nota_credito: false,
    contestata: false, pregressa: false, esercizio_id: 9, gestione_id: 1, ...extra });

const pagina = (extra: Record<string, unknown> = {}) => ({
    data: '2026-12-31', dal: '2026-01-01', stato_esercizio: 'chiuso',
    situazione: { attivo: { gruppi: [], totale: 0 }, passivo: { gruppi: [], totale: 0 }, costi_voci: [], ricavi_voci: [], liquidita_non_contabilizzata: 0, costi: 0, ricavi: 0, risultato_motore: 0, sbilancio: 0, quadra: true },
    sintesi: { liquidita: 521900, in_fondi: 0, crediti_condomini: 163000, debiti_fornitori: 183000, debiti_erario: 4000, spese_anticipate: 122000 },
    risultato_gestione: { quote_emesse: 411000, costi: 413100, risultato: -2100, cumulato: -2100 },
    riepilogo: { dal: '2026-01-01', al: '2026-12-31', stato_esercizio: 'chiuso', righe: [], totale: { iniziale: 0, entrate: 0, uscite: 0, finale: 0 }, giroconti: { entrate: 0, uscite: 0 },
        stornate: { coppie: 0, importo: 0 }, piede_quadra: true, casse_reali_negative: [] },
    liquidita: { liquidita_totale: 521900, libera: 521900, in_fondi: 0, vincolata: 0, generica: 0, altra: 0, altra_voci: [], fondi: [], vincolo_registrato: 0, vincolo_su_fondi: 0,
        vincolo_non_accantonato: 0, scoperto_fondi: 0, avanzo_registrato: 0, gia_speso_acconto: 0, esito_r8: 'quadra' },
    movimento_fondi: { righe: [], totale: { iniziale: 0, accantonato: 0, utilizzato: 0, finale: 0, vincolo: 0, scoperto: null }, nota: '', nota_vincoli: null, nota_saldo: null },
    raccordo: { righe: [], somma: 0, variazione_liquidita: 0, scarto: 0, quadra: true },
    debiti: {
        alla: '2026-12-31',
        fatture: [fattura({}), fattura({ id: 2, numero: 'FT-2', fornitore: 'Idraulica Bianchi', residuo: 118000, scadenza: '2027-01-20' }), fattura({ id: 3, numero: 'FT-3', residuo: 15000, contestata: true })],
        totale_residui: 183000, saldo_fornitori: 171000, saldo_erario: 4000, erario_su_fatture_non_pagate: 4000, scarto: -12000,
        scarto_voci: [{ voce: 'pagato in più a un fornitore', importo: -12000, fatture: ['FT-9'] }],
    },
    per_gestione: {
        righe: [
            { gestione: { id: 1, nome: 'Ordinaria 2026', tipo: 'ordinaria' }, costi: 412850, quote_emesse: 411000, crediti: 41000, debiti: 85000, cumulato_opera: null },
            { gestione: { id: 2, nome: 'Facciata', tipo: 'straordinaria' }, costi: 120000, quote_emesse: 0, crediti: 0, debiti: 375000, cumulato_opera: { dal: '2025-01-01', consuntivo: 395000 } },
        ],
        senza_voce: 250, senza_gestione: { quote_emesse: 0, crediti: 0, debiti: 0 }, differenza_debiti: 0,
        totale: { costi: 533100, quote_emesse: 411000, crediti: 41000, debiti: 460000 }, fatture_altra_gestione: ['FX'],
        nota_altra_gestione: 'Una fattura ha voci di un\'altra gestione (FX): il costo sta nel blocco della voce, il debito e il pagato nel blocco della gestione della fattura.',
        nota_liquidita: 'La liquidità e i fondi non si dividono per gestione: la liquidità è del condominio.',
    },
    controlli: [],
    ...extra,
});

let w: VueWrapper | null = null;
const monta = (extra: Record<string, unknown> = {}) => {
    w?.unmount();
    w = mount(Pagina, {
        props: { condominio: { id: 3, nome: 'Via Roma' }, condomini: [], esercizio: { id: 9 }, esercizi: [], pagina: pagina(extra) } as any,
        global: { stubs: { GestionaleLayout: { template: '<div><slot /></div>' }, MovimentiLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: true, DropdownMenu: true } },
    });

    return w;
};
afterEach(() => { w?.unmount(); w = null; });
const testo = (s: string) => s.replace(/\s+/g, ' ');

describe('la situazione patrimoniale alla data', () => {
    test('le fatture aperte stanno nella pagina anche per un esercizio finito, con la data della situazione, la contestata detta, e senza «Paga»', () => {
        // Oggi è il 15/02/2027 a Roma: la FT-2 (scadenza 20/01/2027) oggi è scaduta, al 31/12/2026 no.
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2027-02-15T09:00:00Z'));
        const sezione = monta().find('[data-test="fatture-aperte"]');
        vi.useRealTimers();
        expect(testo(sezione.text())).toContain('Fatture aperte al 31/12/2026');
        const righe = sezione.findAll('[data-test="fattura-aperta"]').map((r) => testo(r.text()));
        expect(righe).toHaveLength(3);
        expect(righe[2]).toContain('contestata');
        // La scadenza si confronta con la data della situazione: la FT-2 scade dopo il 31/12, non è scaduta a quella data.
        expect(righe[0]).toContain('scaduta');
        expect(righe[1]).not.toContain('scaduta');
        expect(sezione.text()).not.toContain('Paga');
        expect(monta({ stato_esercizio: 'aperto' }).find('[data-test="fatture-aperte"]').text()).toContain('Paga');
    });

    test('la riga con i debiti dice i nomi della differenza; sotto l\'Erario le ritenute delle fatture non pagate; la frase sui debiti che non sono fatture', () => {
        const t = testo(monta().find('[data-test="fatture-aperte"]').text());
        expect(testo(monta().find('[data-test="riga-debiti"]').text())).toBe('Fatture aperte € 1.830,00 − pagato in più a un fornitore (FT-9) € 120,00 = debiti verso fornitori a giornale € 1.710,00.');
        expect(t).toContain('di cui € 40,00 di ritenute su fatture non ancora pagate: fino al pagamento sono un debito verso il fornitore');
        expect(t).toContain('Contiene i debiti registrati come fatture');
        expect(testo(monta().find('[data-test="erario-non-pagate"]').text())).toContain('di cui € 40,00');
        expect(monta({ debiti: { ...pagina().debiti, erario_su_fatture_non_pagate: 0 } }).find('[data-test="erario-non-pagate"]').exists()).toBe(false);
    });

    test('le ritenute rimaste da una compensazione con una nota senza ritenuta si leggono sotto l\'Erario, con il collegamento alla fattura', () => {
        const frase = '€ 8,27 restano sui debiti verso l\'Erario da una compensazione con una nota senza ritenuta (FT-R con NC-R)';
        const sezione = monta({ debiti: { ...pagina().debiti, erario_da_compensazioni: [{ fattura_id: 12, fattura: 'FT-R', note: ['NC-R'], fornitore: 'Idraulica', importo: 827, frase }] } })
            .find('[data-test="erario-compensazioni"]');
        expect(testo(sezione.text())).toContain(frase);
        expect(sezione.find('a').attributes('href')).toContain('12');
        expect(monta().find('[data-test="erario-compensazioni"]').exists()).toBe(false);
    });

    test('le ritenute versate fuori dal programma senza registrazioni si nominano sotto l\'Erario, con il collegamento alla delega', () => {
        const frase = '€ 300,00 versati fuori dal programma il 16/07/2026 senza registrazioni: restano sui debiti verso l\'Erario finché non li chiude la registrazione già fatta';
        const sezione = monta({ debiti: { ...pagina().debiti, erario_versate_fuori: [{ delega_id: 41, importo: 30000, data_versamento: '2026-07-16', frase }] } })
            .find('[data-test="erario-versate-fuori"]');
        expect(testo(sezione.text())).toContain(frase);
        expect(sezione.find('a').attributes('href')).toContain('41');
        expect(monta().find('[data-test="erario-versate-fuori"]').exists()).toBe(false);
    });

    test('dentro i crediti, le spese anticipate per singole unità; la didascalia dice tutte e due le cose', () => {
        const t = testo(monta().text());
        expect(t).toContain('quote emesse e non incassate, e spese anticipate per singole unità');
        expect(testo(monta().find('[data-test="spese-anticipate"]').text())).toContain('€ 1.220,00');
        expect(monta({ sintesi: { ...pagina().sintesi, spese_anticipate: 0 } }).find('[data-test="spese-anticipate"]').exists()).toBe(false);
    });

    test('un blocco per gestione, il totale del condominio, il cumulato dell\'opera, la fattura con le voci di un\'altra gestione, la liquidità del condominio', () => {
        const g = monta().find('[data-test="per-gestione"]');
        expect(testo(g.find('[data-gestione="2"]').text())).toContain('cumulato dell\'opera dal 01/01/2025: € 3.950,00');
        expect(g.find('tfoot').findAll('td').map((td) => testo(td.text()))).toEqual(['Condominio', '€ 5.331,00', '€ 4.110,00', '€ 410,00', '€ 4.600,00']);
        expect(testo(g.text())).toContain('(FX)');
        expect(g.text()).toContain('la liquidità è del condominio');
    });

    test('la scheda «Situazione patrimoniale» del rendiconto: accesa nella riga delle schede; i controlli e la cassa stanno nelle loro schede', () => {
        const p = monta();
        expect(p.find('[data-scheda="situazione"]').attributes('aria-current')).toBe('page');
        expect(p.findAll('[data-scheda]')).toHaveLength(8);
        expect(p.findAll('[data-test="altre-schede"] a').map((a) => a.attributes('href'))).toEqual(['/gestionale/3/esercizi/9/rendiconto/controlli', '/gestionale/3/esercizi/9/rendiconto/cassa']);
        expect(p.text()).not.toContain('Controlli di quadratura');
    });

    test('la guida del risultato di gestione parla come la stampa: l\'avanzo o il disavanzo, e che cosa farne lo decide l\'assemblea', () => {
        w?.unmount();
        w = mount(Pagina, {
            props: { condominio: { id: 3, nome: 'Via Roma' }, condomini: [], esercizio: { id: 9 }, esercizi: [], pagina: pagina() } as any,
            global: { stubs: { GestionaleLayout: { template: '<div><slot /></div>' }, MovimentiLayout: { template: '<div><slot /></div>' }, DropdownMenu: true,
                PageHeaderGuide: { props: ['guides'], template: '<div><p v-for="g in guides" :key="g.title" data-guida>{{ g.title }}: {{ g.description }}</p></div>' } } },
        });
        const guida = testo(w.findAll('[data-guida]').map((g) => g.text()).find((t) => t.startsWith('Il risultato di gestione')) ?? '');
        expect(guida).toContain('l\'avanzo o il disavanzo; che cosa farne lo decide l\'assemblea');
        expect(guida).not.toContain('conguaglio');
    });

    test('nessuna delle parole che il rendiconto non dice mai di sé', () => {
        const t = monta().text().toLowerCase();
        for (const parola of ['pronto', 'conforme', 'corretto', 'approvabile', 'in regola', 'tutto in ordine']) {
            expect(t).not.toContain(parola);
        }
    });

    /** La pagina con le sue guide a video (il titolo e la descrizione di ognuna), per leggerne il testo. */
    const conGuide = (extra: Record<string, unknown> = {}) => {
        w?.unmount();
        w = mount(Pagina, {
            props: { condominio: { id: 3, nome: 'Via Roma' }, condomini: [], esercizio: { id: 9 }, esercizi: [], pagina: pagina(extra) } as any,
            global: { stubs: { GestionaleLayout: { template: '<div><slot /></div>' }, MovimentiLayout: { template: '<div><slot /></div>' }, DropdownMenu: true,
                PageHeaderGuide: { props: ['guides'], template: '<div><p v-for="g in guides" :key="g.title" data-guida>{{ g.title }}: {{ g.description }}</p></div>' } } },
        });

        return w;
    };

    test('Coda 561 — la guida dei controlli non dice che alcuni non compaiono: sono sempre tutti', () => {
        const guida = testo(conGuide().findAll('[data-guida]').map((g) => g.text()).find((t) => t.startsWith('I controlli, con i numeri veri')) ?? '');

        expect(guida).toContain('Quando uno non torna, la riga dice che cosa fare.');
        expect(guida).not.toContain('non può eseguire');
    });

    test('Coda 562 — la quadratura dice che è la regola del Libro Giornale, dare uguale avere, applicata ai saldi dei conti e non ai movimenti', () => {
        const quadratura = testo(monta().text());

        expect(quadratura).toContain('È la stessa regola del Libro Giornale, dare uguale avere, ma applicata ai saldi dei conti e non ai movimenti: il totale del giornale è più grande, ed è nel controllo «Partita doppia».');
        expect(quadratura).not.toContain('È la stessa uguaglianza del Libro Giornale');
        expect(quadratura).not.toContain('si compenseranno');
    });

    test('Coda 562, SA1 — la differenza fra le quote e i costi non è detta il risultato di gestione: dal secondo esercizio è il cumulato, e il risultato dell\'esercizio sta nel suo riquadro', () => {
        const quadratura = testo(monta().text());

        expect(quadratura).toContain('I costi stanno fra le attività: sono spese sostenute per conto dei condòmini, e ci restano anche dopo «Approva il …»: quando il conguaglio passa nel nuovo esercizio cambia solo il nome del loro gruppo. Le quote emesse ai condòmini stanno fra le passività come debito della gestione.');
        expect(quadratura).toContain('Quote e costi si accumulano dal primo esercizio: la loro differenza è il cumulato da conguagliare, in fondo alla pagina; il risultato di questo esercizio è nel riquadro del risultato di gestione, in cima.');
        expect(quadratura).not.toContain('la differenza fra le quote e i costi è il risultato di gestione');
    });

    test('Coda 568, SA8 — il riquadro del risultato di gestione dice «quote registrate in questo esercizio», come la Sintesi, il riepilogo e le stampe', () => {
        const riquadro = testo(monta().find('[data-test="risultato-gestione-termini"]').text());

        expect(riquadro).toBe('quote registrate in questo esercizio € 4.110,00 − costi € 4.131,00');
        expect(testo(monta().text())).not.toContain('quote emesse € ');
    });

    test('la rettifica di un anno chiuso scritta in questo esercizio: la riga «rettifica di esercizi precedenti» nel riquadro e una colonna per gestione; senza, niente', () => {
        // Il 2027: nessuna rata emessa, la rettifica delle rate del 2026 −€ 1.220,00, il risultato −€ 1.220,00.
        const con = monta({
            risultato_gestione: { quote_emesse: 0, rettifica_esercizi_precedenti: -122000, costi: 0, risultato: -122000, cumulato: 0 },
            per_gestione: { ...pagina().per_gestione,
                righe: [{ gestione: { id: 1, nome: 'Balconi', tipo: 'straordinaria' }, costi: 0, quote_emesse: 0, rettifica_esercizi_precedenti: -122000, crediti: 122000, debiti: 0, cumulato_opera: null }],
                totale: { costi: 0, quote_emesse: 0, rettifica_esercizi_precedenti: -122000, crediti: 122000, debiti: 0 } },
        });
        // Il segno davanti alla voce, mai dentro la cifra.
        expect(testo(con.find('[data-test="risultato-gestione-termini"]').text())).toBe('quote registrate in questo esercizio € 0,00 − rettifica di esercizi precedenti € 1.220,00 − costi € 0,00');
        const positiva = monta({ risultato_gestione: { quote_emesse: 0, rettifica_esercizi_precedenti: 5000, costi: 0, risultato: 5000, cumulato: 0 } });
        expect(testo(positiva.find('[data-test="risultato-gestione-termini"]').text())).toBe('quote registrate in questo esercizio € 0,00 + rettifica di esercizi precedenti € 50,00 − costi € 0,00');
        expect(con.find('[data-test="rettifica-esercizi-precedenti"]').text()).toContain('esercizio chiuso');
        expect(con.find('[data-test="colonna-rettifica"]').exists()).toBe(true);
        expect(testo(con.find('[data-gestione="1"]').text())).toContain('€ -1.220,00');

        const senza = monta();
        expect(senza.find('[data-test="rettifica-esercizi-precedenti"]').exists()).toBe(false);
        expect(senza.find('[data-test="colonna-rettifica"]').exists()).toBe(false);
    });

    test('Coda 560, SA9 — a zero il risultato di gestione dice «in pareggio»; sopra zero e sotto zero il riquadro dice «Avanzo» e «Disavanzo», senza la parentesi', () => {
        const con = (risultato: number) => {
            const riquadro = monta({ risultato_gestione: { quote_emesse: 411000, costi: 411000 - risultato, risultato, cumulato: risultato } });

            return { cifra: testo(riquadro.find('[data-test="risultato-gestione"]').text()), pagina: testo(riquadro.text()) };
        };

        expect(con(0).cifra).toBe('€ 0,00 (in pareggio)');
        expect(con(0).pagina).toContain('Risultato di gestione');
        expect(con(500).cifra).toBe('€ 5,00');
        expect(con(500).pagina).toContain('Avanzo di gestione');
        expect(con(-500).cifra).toBe('€ -5,00');
        expect(con(-500).pagina).toContain('Disavanzo di gestione');
    });

    test('Coda 564 — la situazione di un esercizio finito dice «finito» come la Sintesi, non «chiuso»; quella di uno aperto dice «a oggi»', () => {
        const finito = testo(monta({ stato_esercizio: 'chiuso' }).text());
        const aperto = testo(monta({ stato_esercizio: 'aperto' }).text());

        expect(finito).toContain('esercizio finito: fotografia alla data di fine');
        expect(finito).not.toContain('esercizio chiuso');
        expect(finito).toContain('la data di fine per uno finito');
        expect(aperto).toContain('fotografia a oggi');
        expect(aperto).not.toContain('esercizio finito: fotografia');
        // La guida della fotografia usa la stessa parola.
        const guida = testo(conGuide().findAll('[data-guida]').map((g) => g.text()).find((t) => t.startsWith('Una fotografia, non un flusso')) ?? '');
        expect(guida).toContain('la data di fine per uno finito');
        expect(guida).not.toContain('per uno chiuso');
    });

    test('Coda 566 — i testi non promettono: dicono che cosa il programma non fa oggi e che cosa fa l\'amministratore', () => {
        const segnalazione = { liquidita: { ...pagina().liquidita, esito_r8: 'segnalazione' } };
        const testoPagina = testo(monta(segnalazione).text());

        for (const promessa of ['(in arrivo)', 'in arrivo', 'finché non ci sarà', 'diventerà', 'con quale modulo lo farà', 'non fa ancora', 'arriverà', 'potrà riportare', 'fino alla chiusura guidata', 'con la chiusura guidata', 'si compenseranno']) {
            expect(testoPagina).not.toContain(promessa);
        }
        expect(testoPagina).toContain('Il programma non dà il residuo vincolato di un fondo alla data di fine, perché i vincoli dichiarati non hanno una data: il saldo di ogni cassa fondo a quella data è nella situazione patrimoniale, e i suoi movimenti nel mastrino del suo conto.');
        // Il registro di contabilità non ha le casse fondo, i contributi versati non hanno una data: la frase non manda lì (SA4).
        expect(testoPagina).not.toContain('registro di contabilità');
        expect(testoPagina).not.toContain('lo ricavi dai contributi versati');
        // Il debito che non è una fattura ha il suo posto: l'elenco «Altri debiti certi» della nota sintetica, e la pagina lo dice.
        expect(testoPagina).toContain('scrivilo nella nota sintetica, nell\'elenco «Altri debiti certi»: compare qui sotto la riga, fuori dal giornale e dai totali.');
        expect(testoPagina).toContain('Cosa questa pagina non fa');
        expect(testoPagina).toContain('Il programma non ha la riconciliazione bancaria; il saldo alla fine dell\'esercizio si confronta nella nota sintetica, se scrivi il saldo che dice la banca.');
        expect(testoPagina).toContain('La chiusura si fa dalla pagina «Approva»; la fotografia al 31/12 di un esercizio finito si rifà a ogni lettura, con le registrazioni che ci sono.');
        expect(testoPagina).not.toContain('chiusura guidata');
    });
});

describe('la guida della scheda', () => {
    test('il pulsante «Guida» dell\'intestazione, uno solo, apre la guida della scheda «Situazione patrimoniale»', async () => {
        w?.unmount();
        const slot = { template: '<div><slot /></div>' };
        w = mount(Pagina, {
            props: { condominio: { id: 3, nome: 'Via Roma' }, condomini: [], esercizio: { id: 9, nome: 'Esercizio 2026' }, esercizi: [], pagina: pagina() } as any,
            global: { stubs: { GestionaleLayout: slot, MovimentiLayout: slot, DropdownMenu: true,
                PageHeaderGuide: { props: { hasTextGuide: Boolean, textGuideTitle: String }, emits: ['open-text-guide'],
                template: '<div><button v-if="hasTextGuide" type="button" data-testid="apri-guida" @click="$emit(\'open-text-guide\')">{{ textGuideTitle }}</button><slot name="actions" /></div>' },
                RendicontoSituazioneGuide: { props: ['open'], template: '<div v-if="open" data-testid="guida-aperta" />' } } },
        });
        expect(w.find('[data-testid="guida-aperta"]').exists()).toBe(false);
        expect(w.findAll('button').filter((b) => b.text().trim() === 'Guida')).toHaveLength(1);
        const pulsante = w.get('[data-testid="apri-guida"]');
        expect(pulsante.text().trim()).toBe('Guida');
        await pulsante.trigger('click');
        expect(w.find('[data-testid="guida-aperta"]').exists()).toBe(true);
    });
});

describe('che cosa la pagina non fa (Coda 902)', () => {
    test('non dice più che non dichiara mai i conti «in pari», perché a zero il risultato di gestione dice «in pareggio»', () => {
        const t = testo(monta({ risultato_gestione: { quote_emesse: 413100, costi: 413100, risultato: 0, cumulato: 0 } }).text());

        expect(t).toContain('(in pareggio)');
        expect(t).toContain('Non ha conti di ricavo: le quote chieste ai condòmini sono un debito della gestione, e le entrate da terzi riducono i costi.');
        expect(t).not.toContain('in pari»');
    });
});

