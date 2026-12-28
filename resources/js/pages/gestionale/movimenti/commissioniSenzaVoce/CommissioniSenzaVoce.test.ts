// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'elenco delle commissioni senza voce e «Assegna la voce» in blocco: una gestione alla volta, la scelta di una, di alcune o di tutte, la voce
 * proposta, l'anteprima con il numero e l'importo, e il corpo con gli id scelti (il server li ricontrolla). In un esercizio chiuso le commissioni
 * si vedono e non si scelgono. Le date arrivano `aaaa-mm-gg` e si scrivono gg/mm/aaaa; gli importi sono in centesimi.
 *
 * Il lato del server è in `tests/Feature/Gestionale/CommissioniSenzaVoceTest.php`.
 */

import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { nextTick } from 'vue';

const post = vi.fn();
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    router: { post: (...a: unknown[]) => post(...a), visit: vi.fn() },
    usePage: () => ({ props: { flash: {}, errors: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));

import CommissioniSenzaVoce from './CommissioniSenzaVoce.vue';

(globalThis as any).route = (nome: string, p: Record<string, unknown> = {}) => `/${nome}/${p.condominio ?? ''}/${p.esercizio ?? ''}`;
const mocks = { route: (globalThis as any).route };
const stubs = { GestionaleLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: true, Head: { template: '<span />' } };

const commissione = (id: number, data: string, importo = 250, extra: Record<string, unknown> = {}) => ({
    id, righe: [{ riga_id: id, scrittura_id: id + 1000, protocollo: `PAG-2026-0000${id}`, data, importo, tipo: 'commissione' }],
    fornitore: 'Fornitore Test Srl', gestione_id: 10, gestione: 'Ordinaria', importo, assegnabile: true, motivo: null, ...extra,
});

let pagina: VueWrapper | null = null;

async function apri(sovrascrivi: Record<string, unknown> = {}) {
    post.mockReset();
    pagina = mount(CommissioniSenzaVoce, {
        attachTo: document.body,
        props: {
            condominio: { id: 28, nome: 'Condominio Demo KM' },
            condomini: [],
            esercizio: { id: 41, nome: 'Esercizio 2026', stato: 'aperto', aperto: true },
            commissioni: [commissione(1, '2026-04-10'), commissione(2, '2026-05-02'), commissione(3, '2026-06-18')],
            totale: { numero: 3, importo: 750 },
            frase_chiuso: null,
            voci: [{ id: 5, label: 'Spese bancarie', gestione_id: 10 }, { id: 9, label: 'Bancarie del tetto', gestione_id: 20 }],
            proposte: [{ gestione_id: 10, voce_id: 5 }],
            ...sovrascrivi,
        } as never,
        global: { stubs, mocks },
    });
    await nextTick();

    return pagina.vm as any;
}

afterEach(() => {
    pagina?.unmount();
    pagina = null;
    document.body.innerHTML = '';
});

describe('le commissioni senza voce', () => {
    test('una riga per commissione, con la data scritta per esteso e l\'importo in euro; il totale', async () => {
        await apri();
        const righe = pagina!.findAll('[data-riga="commissione"]');

        expect(righe).toHaveLength(3);
        expect(righe[0].text().replace(/ /g, ' ')).toContain('10/04/2026');
        expect(righe[0].text().replace(/ /g, ' ')).toContain('€ 2,50');
        expect(pagina!.find('[data-testo="totale"]').text().replace(/ /g, ' ')).toBe('3 commissioni senza voce, per € 7,50.');
    });

    test('una voce tolta torna nell\'elenco di sopra e si vede subito, anche se l\'elenco era vuoto', async () => {
        await apri({ commissioni: [], totale: { numero: 0, importo: 0 } });
        expect(pagina!.findAll('[data-riga="commissione"]')).toHaveLength(0);

        await pagina!.setProps({ commissioni: [commissione(2, '2026-05-02')], totale: { numero: 1, importo: 250 } } as never);
        await nextTick();

        expect(pagina!.findAll('[data-riga="commissione"]')).toHaveLength(1);
    });

    test('«tutte le N», la voce proposta e l\'anteprima con il numero e l\'importo; la conferma manda gli id scelti', async () => {
        const stato = await apri();
        stato.scegliTutte();
        await nextTick();

        expect(stato.voceId).toBe(5);
        stato.mostraAnteprima = true;
        await nextTick();
        expect(pagina!.find('[data-blocco="anteprima"]').text().replace(/ /g, ' ')).toContain('3 commissioni per € 7,50 prendono la voce «Spese bancarie»');

        stato.conferma();
        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/admin.gestionale.esercizi.commissioni-senza-voce.assegna/28/41');
        expect(post.mock.calls[0][1]).toEqual({ commissioni: [1, 2, 3], voce_id: 5 });
    });

    test('«tutte le N» sceglie solo quelle che si possono assegnare: uno storno che non si offre resta fuori dal corpo', async () => {
        const stato = await apri({
            commissioni: [commissione(1, '2026-04-10'), commissione(2, '2026-05-02'), commissione(4, '2026-06-01', -250, { assegnabile: false, motivo: 'Storno di un altro esercizio.' })],
            totale: { numero: 3, importo: 250 },
        });
        stato.scegliTutte();
        stato.mostraAnteprima = true;
        await nextTick();

        expect(pagina!.find('[data-blocco="anteprima"]').text().replace(/\u00a0/g, ' ')).toContain('2 commissioni per € 5,00');
        stato.conferma();
        expect(post.mock.calls[0][1]).toEqual({ commissioni: [1, 2], voce_id: 5 });
    });

    test('senza commissioni scelte o senza voce non si assegna', async () => {
        const stato = await apri({ proposte: [] });
        stato.conferma();
        expect(post).not.toHaveBeenCalled();
        stato.scelte = [1];
        stato.conferma();
        expect(post).not.toHaveBeenCalled();
    });

    test('in un esercizio chiuso le commissioni si vedono, non si scelgono, e la frase lo dice', async () => {
        await apri({
            esercizio: { id: 41, nome: 'Esercizio 2026', stato: 'chiuso', aperto: false },
            commissioni: [commissione(1, '2026-04-10', 250, { assegnabile: false })],
            totale: { numero: 1, importo: 250 },
            frase_chiuso: 'L\'esercizio «Esercizio 2026» è chiuso: le commissioni senza voce restano come sono.',
        });

        expect(pagina!.find('[data-testo="chiuso"]').text()).toContain('è chiuso');
        expect(pagina!.findAll('input[type="checkbox"]')).toHaveLength(0);
        expect(pagina!.text()).not.toContain('Assegna la voce');
    });

    test('lo storno di una commissione che era su una gestione che l\'esercizio non ha si sceglie, con il suo motivo, e la voce si sceglie solo fra quelle delle ordinarie dell\'esercizio', async () => {
        const vm = await apri({
            esercizio: { id: 42, nome: 'Esercizio 2027', stato: 'aperto', aperto: true },
            commissioni: [commissione(4, '2027-02-10', -250, { gestione_id: 20, gestione: 'Tetto', solo_ordinarie: true,
                motivo: 'È lo storno di una commissione dell\'esercizio «Esercizio 2026», che era sulla voce «Spese bancarie» della gestione «Gestione ordinaria»: questo esercizio non ha quella gestione. Si assegna a una voce di un\'ordinaria di questo esercizio, che ne riceve il rimborso; senza voce resta in una riga sua del rendiconto.' })],
            totale: { numero: 1, importo: -250 },
            voci: [
                { id: 9, label: 'Bancarie del tetto', gestione_id: 20, gestione_nome: 'Tetto', gestione_tipo: 'straordinaria', esercizi: [41, 42] },
                { id: 5, label: 'Spese bancarie', gestione_id: 10, gestione_nome: 'Gestione ordinaria', gestione_tipo: 'ordinaria', esercizi: [41] },
                { id: 7, label: 'Spese bancarie 2027', gestione_id: 30, gestione_nome: 'Ordinaria 2027', gestione_tipo: 'ordinaria', esercizi: [42] },
            ],
            proposte: [{ gestione_id: 20, voce_id: 9 }],
        });
        const riga = pagina!.find('[data-riga="commissione"]');
        expect(riga.text()).toContain('Si assegna a una voce di un\'ordinaria di questo esercizio');
        await riga.find('input[type="checkbox"]').setValue(true);
        await nextTick();

        expect(vm.vociDellaScelta.map((v: { id: number }) => v.id)).toEqual([7]);
        // La proposta della gestione del pagamento (la bancaria del tetto) non è fra quelle offerte: il campo resta vuoto.
        expect(vm.voceId).toBeNull();
    });

    test('con lo storno di una regolazione di un esercizio chiuso il titolo, il totale, la frase, la casella e l\'anteprima nominano lo storno', async () => {
        const vm = await apri({
            esercizio: { id: 42, nome: 'Esercizio 2027', stato: 'aperto', aperto: true },
            commissioni: [
                commissione(1, '2027-01-20', 250, { gestione_id: 10 }),
                commissione(4, '2027-02-10', -9600, { gestione_id: 10, natura: 'registrazione', voce_di_entrata: false, solo_ordinarie: true, fornitore: null }),
            ],
            totale: { numero: 2, importo: -9350 },
            voci: [{ id: 7, label: 'Spese generali 2027', gestione_id: 30, gestione_nome: 'Ordinaria 2027', gestione_tipo: 'ordinaria', esercizi: [42] }],
            proposte: [],
        });

        expect(vm.titolo).toBe('Commissioni e storni senza voce');
        expect(pagina!.find('[data-testo="totale"]').text().replace(/\u00a0/g, ' ')).toBe('1 commissione e 1 storno senza voce, per € -93,50.');
        expect(pagina!.find('[data-testo="storni"]').text()).toContain('di spesa per la regolazione e di entrata per l\'incasso');
        const caselle = pagina!.findAll('[data-riga="commissione"] input[type="checkbox"]');
        expect(caselle[1].attributes('aria-label')).toBe('Scegli lo storno PAG-2026-00004');

        await caselle[1].setValue(true);
        vm.voceId = 7;
        vm.mostraAnteprima = true;
        await nextTick();
        expect(pagina!.find('[data-blocco="anteprima"]').text().replace(/\u00a0/g, ' '))
            .toContain('1 storno per € -96,00 prende la voce «Spese generali 2027»: il consuntivo della voce cambia di € -96,00 nell\'esercizio Esercizio 2027.');
    });

    test('senza storni il titolo resta «Commissioni senza voce»', async () => {
        const vm = await apri();
        expect(vm.titolo).toBe('Commissioni senza voce');
        expect(pagina!.find('[data-testo="storni"]').exists()).toBe(false);
    });

    test('lo storno di un incasso da terzi si assegna a una voce di entrata delle ordinarie dell\'esercizio, e l\'anteprima dice l\'incassato; scelto con un\'altra riga, la pagina dice che vanno in due volte e non manda niente', async () => {
        const vm = await apri({
            esercizio: { id: 42, nome: 'Esercizio 2027', stato: 'aperto', aperto: true },
            commissioni: [
                commissione(4, '2027-02-10', 24000, { gestione_id: 10, natura: 'registrazione', voce_di_entrata: true, solo_ordinarie: true, fornitore: null }),
                commissione(5, '2027-02-10', -9600, { gestione_id: 10, natura: 'registrazione', voce_di_entrata: false, solo_ordinarie: true, fornitore: null }),
            ],
            totale: { numero: 2, importo: 14400 },
            voci: [{ id: 7, label: 'Spese generali 2027', gestione_id: 30, gestione_nome: 'Ordinaria 2027', gestione_tipo: 'ordinaria', esercizi: [42] }],
            voci_di_entrata: [
                { id: 8, label: 'Affitto antenna 2027', gestione_id: 30, gestione_nome: 'Ordinaria 2027', gestione_tipo: 'ordinaria', esercizi: [42] },
                { id: 3, label: 'Affitto antenna', gestione_id: 10, gestione_nome: 'Gestione ordinaria', gestione_tipo: 'ordinaria', esercizi: [41] },
            ],
            proposte: [],
        });
        vm.scelte = [4];
        await nextTick();
        expect(vm.vociDellaScelta.map((v: { id: number }) => v.id)).toEqual([8]);
        vm.voceId = 8;
        vm.mostraAnteprima = true;
        await nextTick();
        expect(pagina!.find('[data-blocco="anteprima"]').text().replace(/\u00a0/g, ' '))
            .toContain('1 storno per € 240,00 prende la voce «Affitto antenna 2027»: l\'incassato della voce cambia di € -240,00');

        vm.scelte = [4, 5];
        await nextTick();
        expect(pagina!.find('[data-testo="due-tipi"]').text()).toBe('Lo storno di un incasso da terzi va su una voce di entrata, le commissioni e gli altri storni su una voce di spesa: si assegnano in due volte.');
        expect(vm.puoAssegnare).toBe(false);
        vm.conferma();
        expect(post).not.toHaveBeenCalled();
    });

    test('uno storno che non si offre porta il suo motivo, e non ha la casella', async () => {
        await apri({
            commissioni: [commissione(4, '2027-02-10', -250, { assegnabile: false, motivo: 'È lo storno di una commissione dell\'esercizio «Esercizio 2026», che è chiuso.' })],
            totale: { numero: 1, importo: -250 },
        });
        const riga = pagina!.find('[data-riga="commissione"]');

        expect(riga.text()).toContain('È lo storno di una commissione');
        expect(riga.find('input[type="checkbox"]').exists()).toBe(false);
    });
});

const assegnata = (id: number, voce: string, importo: number, extra: Record<string, unknown> = {}) => ({
    id, righe: [{ riga_id: id, scrittura_id: id + 1000, protocollo: `PAG-2026-0000${id}`, data: '2026-03-12', importo, tipo: 'commissione' }],
    descrizione: 'Commissione · Mario Rossi Impianti s.r.l', gestione_id: 10, voce_id: 5, voce, assegnata_il: '2026-11-07', assegnata_da: 'Vincenzo', importo,
    cambiabile: true, motivo: null, solo_ordinarie: false, natura: 'commissione', voce_di_entrata: false, ...extra,
});
const VOCI = [
    { id: 5, label: 'Pulizie', gestione_id: 10, gestione_nome: 'Ordinaria', gestione_tipo: 'ordinaria', esercizi: [41] },
    { id: 6, label: 'Spese generali', gestione_id: 10, gestione_nome: 'Ordinaria', gestione_tipo: 'ordinaria', esercizi: [41] },
];

describe('«Assegnate da qui»', () => {
    test('una riga per registrazione: data, protocollo con il badge «Storno», la voce di oggi, il giorno e chi, l\'importo', async () => {
        await apri({
            voci: VOCI,
            assegnate: [assegnata(1, 'Pulizie', 250),
                assegnata(3, 'Spese generali', -9600, { natura: 'registrazione', descrizione: 'Storno di una regolazione immediata', solo_ordinarie: true,
                    righe: [{ riga_id: 3, scrittura_id: 1003, protocollo: 'STO-2026-00003', data: '2026-05-20', importo: -9600, tipo: 'storno' }] })],
        });
        const righe = pagina!.findAll('[data-riga="assegnata"]');
        const testo = (i: number) => righe[i].text().replace(/ /g, ' ');

        expect(righe).toHaveLength(2);
        expect(testo(0)).toContain('12/03/2026');
        expect(testo(0)).toContain('PAG-2026-00001');
        expect(testo(0)).toContain('Commissione · Mario Rossi Impianti s.r.l');
        expect(testo(0)).toContain('il 07/11/2026 da Vincenzo');
        expect(testo(0)).toContain('€ 2,50');
        expect(righe[0].text()).not.toContain('Storno');
        expect(righe[1].find('span.rounded-md').text()).toBe('Storno');
        expect(testo(1)).toContain('Spese generali');
    });

    test('«Cambia la voce»: la conferma in linea dice quanto passa e da quale voce a quale; «Conferma» manda le righe e la voce', async () => {
        const vm = await apri({ voci: VOCI, assegnate: [assegnata(1, 'Pulizie', 250), assegnata(2, 'Pulizie', 250)] });
        expect(pagina!.find('[data-testo="scelta-assegnate"]').text()).toBe('Nessuna riga scelta');
        vm.sceltiQui = [1];
        vm.nuovaVoce = 6;
        await nextTick();
        expect(pagina!.find('[data-testo="scelta-assegnate"]').text().replace(/ /g, ' ')).toBe('Scelta 1 riga, € 2,50');

        vm.gesto = 'cambia';
        await nextTick();
        expect(pagina!.find('[data-testo="conferma"]').text().replace(/ /g, ' ')).toBe('€ 2,50 passano da «Pulizie» a «Spese generali», e con loro il riparto.');
        expect(pagina!.find('[data-testo="approvato"]').exists()).toBe(false);

        vm.confermaQui();
        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/admin.gestionale.esercizi.commissioni-senza-voce.cambia/28/41');
        expect(post.mock.calls[0][1]).toEqual({ righe: [1], voce_id: 6 });
    });

    test('con il rendiconto approvato la conferma ha anche la frase del server; «Togli la voce» manda solo le righe', async () => {
        const frase = 'Il rendiconto 2026 è approvato il 15/03/2027: il documento approvato non cambia, e da ora i conti del programma non coincidono più con lui. '
            + 'Se la differenza sposta soldi fra i condòmini, va riportata in assemblea.';
        const vm = await apri({ voci: VOCI, assegnate: [assegnata(1, 'Pulizie', 250)], rendiconto_approvato: frase });
        vm.sceltiQui = [1];
        await nextTick();
        vm.gesto = 'togli';
        await nextTick();

        expect(pagina!.find('[data-testo="conferma"]').text().replace(/ /g, ' ')).toBe('€ 2,50 escono da «Pulizie»: tornano senza voce, fuori dal riparto.');
        expect(pagina!.find('[data-testo="approvato"]').text()).toBe(frase);
        vm.confermaQui();
        expect(post.mock.calls[0][0]).toBe('/admin.gestionale.esercizi.commissioni-senza-voce.togli/28/41');
        expect(post.mock.calls[0][1]).toEqual({ righe: [1] });
    });

    test('righe di due gestioni: la pagina lo dice e non manda niente; senza nuova voce «Cambia» non parte', async () => {
        const vm = await apri({ voci: VOCI, assegnate: [assegnata(1, 'Pulizie', 250), assegnata(2, 'Pulizie', 250, { gestione_id: 20 })] });
        vm.sceltiQui = [1];
        await nextTick();
        expect(vm.puoCambiare).toBe(false);
        vm.sceltiQui = [1, 2];
        vm.nuovaVoce = 6;
        await nextTick();
        expect(pagina!.find('[data-testo="fermo-assegnate"]').text()).toBe('Le righe scelte sono di gestioni diverse: si cambiano una gestione alla volta.');
        vm.gesto = 'cambia';
        vm.confermaQui();
        expect(post).not.toHaveBeenCalled();
    });

    test('una riga che non si cambia non ha la casella e porta il suo perché; con l\'esercizio chiuso niente caselle né pulsanti', async () => {
        await apri({ voci: VOCI, assegnate: [assegnata(1, 'Pulizie', 250, { cambiabile: false, motivo: 'Il suo storno sta in un altro esercizio.' })] });
        const riga = pagina!.find('[data-riga="assegnata"]');
        expect(riga.find('input[type="checkbox"]').exists()).toBe(false);
        expect(riga.text()).toContain('Il suo storno sta in un altro esercizio.');
        pagina!.unmount();
        document.body.innerHTML = '';

        await apri({ esercizio: { id: 41, nome: 'Esercizio 2026', stato: 'chiuso', aperto: false }, commissioni: [], voci: VOCI, assegnate: [assegnata(1, 'Pulizie', 250)] });
        expect(pagina!.findAll('[data-riga="assegnata"]')).toHaveLength(1);
        expect(pagina!.find('[data-blocco="assegnate"] input[type="checkbox"]').exists()).toBe(false);
        expect(pagina!.text()).not.toContain('Cambia la voce');
    });

    test('il menu «Nuova voce» sta nell\'ultima fascia del riquadro: nessun contenitore lo taglia (Coda 1323)', async () => {
        await apri({ voci: VOCI, assegnate: [assegnata(1, 'Pulizie', 250)] });
        let sopra = document.querySelector('#nuova-voce')!.parentElement;
        const tagliano: string[] = [];
        for (; sopra && sopra !== document.body; sopra = sopra.parentElement) {
            if (/(^|\s)overflow(-[xy])?-(hidden|auto|clip|scroll)(\s|$)/.test(sopra.className)) tagliano.push(sopra.className);
        }
        expect(tagliano).toEqual([]);
        expect(document.querySelector('[data-blocco="assegnate"]')!.lastElementChild!.className).toContain('rounded-b-xl');
    });

    test('la pagina ha «Guida», che apre la guida nel cassetto', () => {
        const s = readFileSync(resolve(process.cwd(), 'resources/js/pages/gestionale/movimenti/commissioniSenzaVoce/CommissioniSenzaVoce.vue'), 'utf8');
        expect(s).toContain('<PulsanteGuida @click="mostraGuida = true" />');
        expect(s).toContain('<CommissioniSenzaVoceGuide v-model:open="mostraGuida" />');
    });
});
