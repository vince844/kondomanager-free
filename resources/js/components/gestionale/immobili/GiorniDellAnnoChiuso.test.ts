// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 1008 (decisioni 1231 (1) e 1352 (3), 1.13.0-beta.3): Paola Galli vende l'Interno 3 a Luca Neri con l'atto del 15/06/2025, il 2025 è approvato. Il
 * riquadro «Il 2025 dell'ordinaria resta a Paola Galli» dice le spese approvate (€ 1.374,00) e le due scelte con le frasi del server; di serie «Restano a Paola
 * Galli». Con «Pareggia i giorni del 2025 nel 2026» compaiono le due righe nei saldi (200 giorni su 365 di € 1.374,00 sono € 752,88) e il «Perché» facoltativo;
 * il pannello «Cosa cambierà» ha la sezione «3. I giorni del 2025» e le sezioni dopo si rinumerano.
 */
import { afterEach, describe, expect, test } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import GiorniDellAnnoChiuso from './GiorniDellAnnoChiuso.vue';
import AnteprimaPassaggio from './AnteprimaPassaggio.vue';
import type { GiorniDellAnnoChiuso as Riquadro } from '@/types/gestionale/passaggi';

const pulito = (t: string | null | undefined) => (t ?? '').replace(/\s+/g, ' ').trim();
let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; });

const riquadro: Riquadro = {
    scelta: 'restano', titolo: 'Il 2025 dell\'ordinaria resta a Paola Galli', titolo_pannello: 'I giorni del 2025', importo: 75288, importo_formattato: '€ 752,88',
    spese: 137400, spese_formattate: '€ 1.374,00', atto: '2025-06-15',
    esercizi: [{ id: 1, nome: 'Esercizio 2025', stato: 'approvato', giorni: 200, totale_giorni: 365, spese: 137400, importo: 75288 }], esercizio_in_corso: 'Esercizio 2026',
    frase: 'Le spese approvate del 2025 dell\'Interno 3 sono € 1.374,00, tutte di Paola Galli. Il rendiconto 2025 non cambia; se il rogito dice che Luca Neri paga i suoi giorni, il conto si pareggia nel 2026.',
    etichetta_restano: 'Restano a Paola Galli', frase_restano: 'Chi vende resta obbligato fino alla copia dell\'atto (art. 63 disp. att. c.c.).',
    etichetta_pareggia: 'Pareggia i giorni del 2025 nel 2026', frase_pareggia: 'Dal 15/06 al 31/12 sono 200 giorni su 365: € 752,88 di Luca Neri.',
    titolo_saldi: 'Nei saldi del 2026, con l\'origine «vendita del 15/06/2025»', origine: 'vendita del 15/06/2025',
    righe: [
        { anagrafica_id: 1, nome: 'Paola Galli', importo: -75288, importo_formattato: '€ 752,88', segno: 'credito' },
        { anagrafica_id: 2, nome: 'Luca Neri', importo: 75288, importo_formattato: '€ 752,88', segno: 'debito' },
    ],
    frase_solo_ordinaria: 'Solo l\'ordinaria: le straordinarie seguono la delibera. Si chiedono con la prossima rata o si vedono nel conguaglio del 2026.',
    frase_cosa_cambia: 'Nei saldi del 2026 dell\'ordinaria: credito € 752,88 a Paola Galli, debito € 752,88 a Luca Neri, con l\'origine «vendita del 15/06/2025». Sono 200 giorni su 365 delle spese approvate del 2025 dell\'Interno 3 (€ 1.374,00). Il rendiconto 2025 non cambia.',
    nota: null,
};

describe('il riquadro dei giorni dell\'anno chiuso nella vendita', () => {
    test('le frasi sotto le due scelte sono a 12 px (`text-xs`), non sotto', () => {
        w = mount(GiorniDellAnnoChiuso, { props: { riquadro, modelValue: 'restano', nota: '' } });
        for (const scelta of ['scelta-restano', 'scelta-pareggia']) {
            const frase = w.findAll(`[data-testid="${scelta}"] span span`)[1];
            expect(frase.classes()).toContain('text-xs');
        }
    });

    test('di serie «Restano a Paola Galli»: il titolo, la frase e le due scelte con le frasi del server, niente righe nei saldi', () => {
        w = mount(GiorniDellAnnoChiuso, { props: { riquadro, modelValue: 'restano', nota: '' } });
        expect(pulito(w.get('[data-testid="titolo-giorni-dell-anno-chiuso"]').text())).toBe('Il 2025 dell\'ordinaria resta a Paola Galli');
        expect(pulito(w.get('[data-testid="frase-giorni-dell-anno-chiuso"]').text())).toBe(riquadro.frase);
        expect(w.findAll('[data-testid="scelta-restano"] span span').map((s) => pulito(s.text()))).toEqual(['Restano a Paola Galli', riquadro.frase_restano]);
        expect(w.findAll('[data-testid="scelta-pareggia"] span span').map((s) => pulito(s.text()))).toEqual(['Pareggia i giorni del 2025 nel 2026', riquadro.frase_pareggia]);
        expect((w.get('[data-testid="scelta-restano"] input').element as HTMLInputElement).checked).toBe(true);
        expect(w.find('[data-testid="giorni-saldi"]').exists()).toBe(false);
        expect(w.find('[data-testid="giorni-nota"]').exists()).toBe(false);
    });

    test('il clic su «Pareggia i giorni» manda su la scelta; con la scelta fatta le due righe, il segno, la frase delle sole ordinarie e il «Perché»', async () => {
        w = mount(GiorniDellAnnoChiuso, { props: { riquadro, modelValue: 'restano', nota: '' } });
        await w.get('[data-testid="scelta-pareggia"] input').trigger('change');
        expect(w.emitted('update:modelValue')?.[0]).toEqual(['pareggia']);

        await w.setProps({ modelValue: 'pareggia' });
        const saldi = pulito(w.get('[data-testid="giorni-saldi"]').text());
        expect(saldi).toContain('Nei saldi del 2026, con l\'origine «vendita del 15/06/2025»');
        expect(saldi).toContain('Paola Galli−€ 752,88 a credito');
        expect(saldi).toContain('Luca Neri+€ 752,88 a debito');
        expect(saldi).toContain(riquadro.frase_solo_ordinaria);

        await w.get('[data-testid="giorni-nota"]').setValue('Il rogito divide le spese');
        expect(w.emitted('update:nota')?.[0]).toEqual(['Il rogito divide le spese']);
    });
});

describe('il cassetto delle spese una per una', () => {
    const spesa = (id: number, gruppo: string, data: string, quota: number, compra: number, modo: 'giorni' | 'alla_data' = 'giorni', dove: string | null = null): any => ({
        id, gestione_id: 1, immobile_id: 1, conto_id: 1, voce: gruppo, gruppo, data, descrizione: `Spesa ${id} · Fornitore`, importo: quota, quota,
        quota_formattata: `€ ${(quota / 100).toFixed(2).replace('.', ',')}`, modo, di_chi_compra: compra, di_chi_compra_formattato: `€ ${(compra / 100).toFixed(2).replace('.', ',')}`, dove,
    });
    const conSpese: Riquadro = { ...riquadro, spese_titolo: 'Le spese del 2025 dell\'Interno 3 (3)', spese_frase: 'Di partenza ogni spesa si divide a giorni.', spese_totale_formattato: '€ 1.374,00',
        righe_spese: [spesa(1, 'Luce', '2025-02-10', 6900, 3781), spesa(2, 'Manutenzione', '2025-05-20', 18600, 0, 'alla_data', 'prima dell\'atto: di Paola Galli'), spesa(3, 'Manutenzione', '2025-09-20', 18000, 18000, 'alla_data', 'dopo l\'atto: di Luca Neri')] };

    test('chiuso di partenza, con il titolo e il numero; con «Pareggia» si apre e dice le righe per voce, la scelta, la cifra e «prima/dopo l\'atto»', async () => {
        w = mount(GiorniDellAnnoChiuso, { props: { riquadro: conSpese, modelValue: 'pareggia', nota: '', allaData: [2, 3] } });
        expect(pulito(w.get('[data-testid="giorni-spese-cassetto"]').text())).toBe('Le spese del 2025 dell\'Interno 3 (3)');
        expect(w.find('[data-testid="giorni-spese-elenco"]').exists()).toBe(false);

        await w.get('[data-testid="giorni-spese-cassetto"]').trigger('click');
        const elenco = pulito(w.get('[data-testid="giorni-spese-elenco"]').text());
        expect(elenco).toContain('Luce');
        expect(elenco).toContain('Manutenzione');
        expect(elenco).toContain('10/02/2025');
        expect(elenco).toContain('prima dell\'atto: di Paola Galli');
        expect(elenco).toContain('dopo l\'atto: di Luca Neri');
        // Il totale nelle colonne delle righe: le spese dell'unità e la cifra di chi compra, ciascuna sotto la sua.
        const totale = w!.get('[data-testid="giorni-spese-totale"]').text();
        expect(totale).toContain('€ 1.374,00');
        expect(totale).toContain('di Luca Neri € 752,88');
        // Le due «alla data» sono quelle scelte, la prima a giorni.
        expect(w.get('[data-testid="spesa-3-alla-data"]').classes()).toContain('font-semibold');
        expect(w.get('[data-testid="spesa-1-giorni"]').classes()).toContain('font-semibold');
    });

    test('il clic su «Alla data» e su «A giorni» manda su l\'elenco aggiornato', async () => {
        w = mount(GiorniDellAnnoChiuso, { props: { riquadro: conSpese, modelValue: 'pareggia', nota: '', allaData: [2] } });
        await w.get('[data-testid="giorni-spese-cassetto"]').trigger('click');
        await w.get('[data-testid="spesa-3-alla-data"]').trigger('click');
        expect(w.emitted('update:allaData')?.[0]).toEqual([[2, 3]]);
        await w.get('[data-testid="spesa-2-giorni"]').trigger('click');
        expect(w.emitted('update:allaData')?.[1]).toEqual([[]]);
    });

    test('con «Restano» il cassetto non c\'è', () => {
        w = mount(GiorniDellAnnoChiuso, { props: { riquadro: conSpese, modelValue: 'restano', nota: '' } });
        expect(w.find('[data-testid="giorni-spese"]').exists()).toBe(false);
    });
});

describe('il ripiego a giorni sul totale', () => {
    const frase = 'Le spese una per una non si possono mostrare: una voce del 2025 ha più note di credito che spese. La cifra è divisa a giorni sul totale.';

    test('con «Pareggia» la riga dice perché non c\'è l\'elenco; senza ripiego o con «Restano» non c\'è', () => {
        w = mount(GiorniDellAnnoChiuso, { props: { riquadro: { ...riquadro, spese_ripiego: frase }, modelValue: 'pareggia', nota: '' } });
        expect(pulito(w.get('[data-testid="giorni-spese-ripiego"]').text())).toBe(frase);
        expect(w.find('[data-testid="giorni-spese"]').exists()).toBe(false);
        w.unmount();
        w = mount(GiorniDellAnnoChiuso, { props: { riquadro: { ...riquadro, spese_ripiego: frase }, modelValue: 'restano', nota: '' } });
        expect(w.find('[data-testid="giorni-spese-ripiego"]').exists()).toBe(false);
        w.unmount();
        w = mount(GiorniDellAnnoChiuso, { props: { riquadro, modelValue: 'pareggia', nota: '' } });
        expect(w.find('[data-testid="giorni-spese-ripiego"]').exists()).toBe(false);
    });
});

describe('il pannello «Cosa cambierà» con i giorni dell\'anno chiuso', () => {
    const dati = (giorni: Riquadro | null): any => ({
        nudi: null,
        riferimento: { uscente_fino_al: '2025-12-31', entrante_dal: '2026-01-01', frase: '', data_atto: '2025-06-15', frase_atto: null, stato_atto: 'approvato' },
        anagrafica: { frasi: ['Paola Galli risulterà titolare fino al 31 dicembre 2025.'], pertinenze: [] },
        rate: { stato: 'nessuno', emesse: [], piani_distinti: 0, totale_emesso: 0, totale_emesso_formattato: '€ 0,00', altre: { quote: 0, intestatari: [] }, morosita: null, conguaglio: null,
            piano_da_ricalcolare: null, arretrato: null, spese_dopo_il_decesso: null, giorni_dell_anno_chiuso: giorni, frasi: [] },
        obbligati: { frasi: ['Luca Neri risponde in solido.'], copia_autentica_mancante: false },
        invarianti: { frasi: ['Le teste restano.'], teste: null },
        ordinaria: null, spese_assegnate: [], cancello: { richiesto: false, avvisi: [], motivi: [] },
    });
    const monta = (giorni: Riquadro | null) => mount(AnteprimaPassaggio as never, { props: { dati: dati(giorni), caricamento: false, errore: false } as never });

    test('con il riquadro la sezione «3. I giorni del 2025» dice che cosa si scrive, e «Chi resta obbligato» passa a 4', () => {
        w = monta({ ...riquadro, scelta: 'pareggia' }) as VueWrapper;
        const testo = pulito(w.text());
        expect(pulito(w.get('[data-testid="pannello-giorni-dell-anno-chiuso"]').text())).toContain('3. I giorni del 2025');
        expect(pulito(w.get('[data-testid="pannello-giorni-dell-anno-chiuso"]').text())).toContain('credito € 752,88 a Paola Galli, debito € 752,88 a Luca Neri');
        expect(testo).toContain('4. Chi resta obbligato');
        expect(testo).toContain('5. Cosa non cambia');
    });

    test('senza il riquadro la numerazione è quella di sempre', () => {
        w = monta(null) as VueWrapper;
        expect(w.find('[data-testid="pannello-giorni-dell-anno-chiuso"]').exists()).toBe(false);
        expect(pulito(w.text())).toContain('3. Chi resta obbligato');
        expect(pulito(w.text())).toContain('4. Cosa non cambia');
    });
});
