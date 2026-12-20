// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Le schede delle assemblee nell'elenco (tappa 15): `SchedaInArrivo` (aperta, con le convocazioni, l'ordine del giorno e i pulsanti da 28 px),
 * `SchedaDellAssemblea` (le altre, con i passi e «Tu: …») e `OrdineDelGiorno` (il badge «riservato» con il suo perché).
 */
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { assembleaDiProva, elencoDelCaso } from '@/lib/portale/casiDiProva';
import { CLASSE_AZIONE_DEL_PIEDE, CLASSE_AZIONE_DEL_PIEDE_PIENA } from '@/lib/portale/elenco';
import type { AssembleaInArrivo, AssembleaNellElenco } from '@/types/portale';

const FRASI: Record<string, string> = {
    'portale.assemblee.tu_piede.non_data': 'Tu: non hai ancora dato la delega',
    'portale.assemblee.tu_piede.per_delega': 'Tu: per delega a :delegato',
    'portale.assemblee.tu_piede.assente': 'Tu: assente',
    'portale.assemblee.piede.convocata_il': 'Convocata il :giorno',
    'portale.assemblee.piede.svolta': 'Svolta',
    'portale.assemblee.piede.svolta_il': 'Svolta il :giorno',
    'portale.assemblee.piede.verbale': 'Verbale registrato',
    'portale.assemblee.piede.verbale_il': 'Verbale registrato il :giorno',
    'portale.assemblee.riservato': 'I dettagli sono nell\'avviso che hai ricevuto.',
    'portale.assemblee.riservato_badge': 'riservato',
    'portale.assemblee.settimana.1': 'lunedì',
    'portale.assemblee.settimana.2': 'martedì',
    'portale.assemblee.ore': 'ore :ora',
};
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) =>
        chiave in FRASI
            ? FRASI[chiave].replace(/:(\w+)/g, (t, n) => (valori && n in valori ? String(valori[n]) : t))
            : valori ? `${chiave} ${JSON.stringify(valori)}` : chiave,
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
}));
vi.mock('@inertiajs/vue3', () => ({
    Link: { name: 'Link', props: ['href', 'prefetch'], template: '<a data-link :href="href"><slot /></a>' },
}));

const SchedaInArrivo = (await import('./SchedaInArrivo.vue')).default;
const SchedaDellAssemblea = (await import('./SchedaDellAssemblea.vue')).default;
const OrdineDelGiorno = (await import('./OrdineDelGiorno.vue')).default;

const OGGI = '2026-12-18';
const inArrivo = (): AssembleaInArrivo => elencoDelCaso('con_assemblea').in_arrivo[0];
const chiuse = (): AssembleaNellElenco[] => elencoDelCaso('con_assemblea').anni.flatMap((a) => a.assemblee);

describe('SchedaInArrivo', () => {
    test('il titolo con il tipo, il quadratino del giorno, i badge (stato con il pallino, tipo senza) e la riga sotto', () => {
        const w = mount(SchedaInArrivo, { props: { assemblea: inArrivo(), oggi: OGGI } });
        expect(w.find('[data-campo="titolo"]').text()).toBe('portale.assemblee.tipi.ordinaria');
        expect(w.find('a[data-campo="titolo"]').attributes('href')).toBe('/user/assemblee/990801');
        expect(w.find('[data-campo="numero"]').text()).toBe('15');
        expect(w.findAll('[data-badge]').map((b) => b.attributes('data-badge'))).toEqual(['stato', 'tipo']);
        expect(w.find('[data-badge="stato"] .bg-sky-500').exists()).toBe(true);
        expect(w.find('[data-badge="tipo"] .rounded-full').exists()).toBe(false);
        expect(w.find('[data-campo="testo"]').text()).toContain('portale.assemblee.punti_odg#8');
        expect(w.html()).not.toMatch(/indigo|violet|purple/);
    });

    test('il riquadro grigio: prima convocazione, seconda e luogo, con il giorno della settimana', () => {
        const w = mount(SchedaInArrivo, { props: { assemblea: inArrivo(), oggi: OGGI } });
        expect(w.find('[data-convocazione="prima"] dd').text()).toBe('lunedì 14/12/2026, ore 8:00');
        expect(w.find('[data-convocazione="seconda"] dd').text()).toBe('martedì 15/12/2026, ore 18:30');
        expect(w.find('[data-convocazione="luogo"] dd').text()).toBe('sala condominiale, Via Roma 12');
        const senzaPrima = mount(SchedaInArrivo, { props: { assemblea: { ...inArrivo(), prima: null }, oggi: OGGI } });
        expect(senzaPrima.findAll('[data-convocazione]').map((c) => c.attributes('data-convocazione'))).toEqual(['seconda', 'luogo']);
        const senza = mount(SchedaInArrivo, { props: { assemblea: { ...inArrivo(), prima: null, seconda: null, luogo: null }, oggi: OGGI } });
        expect(senza.find('[data-convocazioni]').exists()).toBe(false);
    });

    test('l\'ordine del giorno in due colonne con il «riservato» e il suo perché per chi legge lo schermo', () => {
        const w = mount(SchedaInArrivo, { props: { assemblea: inArrivo(), oggi: OGGI } });
        expect(w.find('[data-ordine-del-giorno]').classes()).toContain('md:columns-2');
        expect(w.findAll('[data-punto]').map((p) => p.attributes('data-punto'))).toEqual(['1', '2', '3', '4', '5', '6', '7', '8']);
        const riservato = w.find('[data-punto="6"] [data-campo="riservato"]');
        expect(riservato.text()).toBe('riservato');
        expect(riservato.attributes('title')).toBe('I dettagli sono nell\'avviso che hai ricevuto.');
        expect(w.find('[data-punto="6"] .sr-only').text()).toBe('I dettagli sono nell\'avviso che hai ricevuto.');
        expect(w.find('[data-punto="5"] [data-campo="riservato"]').exists()).toBe(false);
    });

    test('«Apri» e «Dai la delega» sono alti 28 px come le azioni del piede; «Cambia la delega» con la delega già data; senza delega solo «Apri»', () => {
        const w = mount(SchedaInArrivo, { props: { assemblea: inArrivo(), oggi: OGGI } });
        const apri = w.find('[data-azione="apri"]');
        const delega = w.find('[data-azione="delega"]');
        expect(apri.attributes('href')).toBe('/user/assemblee/990801');
        expect(delega.attributes('href')).toBe('/user/assemblee/990801?delega=1');
        for (const classe of CLASSE_AZIONE_DEL_PIEDE.split(' ').filter((c) => c.startsWith('h-'))) {
            expect(apri.classes()).toContain(classe);
        }
        expect(apri.classes()).toContain('h-7');
        expect(delega.classes()).toContain('h-7');
        expect(CLASSE_AZIONE_DEL_PIEDE_PIENA).toContain('bg-neutral-950');
        expect(delega.classes()).toContain('bg-neutral-950');
        expect(delega.text()).toBe('portale.assemblee.dai_la_delega');

        const data = { ...inArrivo(), tu: { come: 'delega' as const, delegato: 'Lucia Bianchi' } };
        expect(mount(SchedaInArrivo, { props: { assemblea: data, oggi: OGGI } }).find('[data-azione="delega"]').text()).toBe('portale.delega.cambia');

        const senza = mount(SchedaInArrivo, { props: { assemblea: { ...inArrivo(), puo_delegare: false, delega_href: null }, oggi: OGGI } });
        expect(senza.find('[data-azione="delega"]').exists()).toBe(false);
        expect(senza.find('[data-azione="apri"]').exists()).toBe(true);
    });

    test('nel piede i passi «Convocata il 20/11 → Svolta → Verbale registrato» e a destra «Tu: …»; senza «tu» niente', () => {
        const w = mount(SchedaInArrivo, { props: { assemblea: inArrivo(), oggi: OGGI } });
        expect(w.findAll('[data-passo]').map((p) => [p.attributes('data-passo'), p.attributes('data-fatto'), p.text()])).toEqual([
            ['convocata', 'true', 'Convocata il 20/11'],
            ['svolta', 'false', 'Svolta'],
            ['verbale', 'false', 'Verbale registrato'],
        ]);
        expect(w.find('[data-piede] [data-campo="tu"]').text()).toBe('Tu: non hai ancora dato la delega');
        // L'in arrivo ha il piede sempre aperto, anche sul telefono.
        expect(w.find('[data-azione="dettagli"]').exists()).toBe(false);
        const senzaTu = mount(SchedaInArrivo, { props: { assemblea: { ...inArrivo(), tu: null }, oggi: OGGI } });
        expect(senzaTu.find('[data-campo="tu"]').exists()).toBe(false);
    });
});

describe('SchedaDellAssemblea', () => {
    test('il titolo con il tipo, i badge «Chiusa» e il tipo, la riga con i punti e la convocazione in cui si è tenuta', () => {
        const [prima] = chiuse();
        const w = mount(SchedaDellAssemblea, { props: { assemblea: prima, oggi: OGGI } });
        expect(w.find('a[data-campo="titolo"]').text()).toBe('portale.assemblee.tipi.straordinaria');
        expect(w.find('[data-badge="stato"]').text()).toBe('portale.assemblee.stati.chiusa');
        expect(w.find('[data-badge="stato"] .rounded-full').exists()).toBe(true);
        expect(w.find('[data-badge="tipo"]').text()).toBe('portale.assemblee.tipi_brevi.straordinaria');
        expect(w.find('[data-campo="testo"]').text()).toContain('portale.assemblee.riga.tenuta_seconda');
        // Le altre hanno il piede chiuso al telefono, come la bacheca.
        expect(w.find('[data-azione="dettagli"]').exists()).toBe(true);
    });

    test('i passi con i giorni e «Tu: …» con il delegato in grassetto; senza verbale nel portale niente «Tu»', () => {
        const delegata = chiuse().find((a) => a.tu?.come === 'per_delega')!;
        const w = mount(SchedaDellAssemblea, { props: { assemblea: delegata, oggi: OGGI } });
        expect(w.findAll('[data-passo]').map((p) => p.text())).toEqual(['Convocata il 05/03', 'Svolta il 20/03', 'Verbale registrato il 27/03']);
        expect(w.find('[data-campo="tu"]').text()).toBe('Tu: per delega a Lucia Bianchi');
        expect(w.find('[data-campo="tu"] strong').text()).toBe('Lucia Bianchi');

        const senza = mount(SchedaDellAssemblea, { props: { assemblea: { ...delegata, tu: null }, oggi: OGGI } });
        expect(senza.find('[data-campo="tu"]').exists()).toBe(false);
    });

    test('annullata: il badge rosso e il passo «Annullata»; deserta: il badge in ardesia e la riga «andata deserta»', () => {
        const annullata = { ...chiuse()[0], stato: 'annullata' as const, tenuta_in: null, tu: null, passi: [{ chiave: 'convocata' as const, giorno: '2026-10-10', fatto: true }, { chiave: 'annullata' as const, giorno: '2026-10-26', fatto: true }] };
        const a = mount(SchedaDellAssemblea, { props: { assemblea: annullata, oggi: OGGI } });
        expect(a.find('[data-badge="stato"] .bg-red-500').exists()).toBe(true);
        expect(a.findAll('[data-passo]').map((p) => p.attributes('data-passo'))).toEqual(['convocata', 'annullata']);
        expect(a.find('[data-campo="testo"]').text()).toContain('portale.assemblee.riga.annullata');

        const deserta = { ...annullata, stato: 'deserta' as const, passi: [{ chiave: 'convocata' as const, giorno: '2026-10-10', fatto: true }, { chiave: 'deserta' as const, giorno: '2026-10-20', fatto: true }] };
        const d = mount(SchedaDellAssemblea, { props: { assemblea: deserta, oggi: OGGI } });
        expect(d.find('[data-badge="stato"]').text()).toBe('portale.assemblee.stati.deserta');
        expect(d.find('[data-badge="stato"] .bg-red-500').exists()).toBe(false);
        expect(d.find('[data-campo="testo"]').text()).toContain('portale.assemblee.riga.deserta');
        expect(d.html()).not.toMatch(/indigo|violet|purple/);
    });

    test('con la prima deserta la riga lo dice', () => {
        const [prima] = chiuse();
        const w = mount(SchedaDellAssemblea, { props: { assemblea: { ...prima, prima_deserta: true }, oggi: OGGI } });
        expect(w.find('[data-campo="testo"]').text()).toContain('portale.assemblee.riga.prima_deserta_tenuta_seconda');
    });
});

describe('OrdineDelGiorno', () => {
    test('con la frase (la pagina) il perché del «riservato» sta sotto il punto; senza, solo nel badge', () => {
        const punti = assembleaDiProva(990801).punti;
        const con = mount(OrdineDelGiorno, { props: { punti, conFrase: true } });
        expect(con.find('[data-punto="6"] [data-campo="frase-riservato"]').text()).toBe('I dettagli sono nell\'avviso che hai ricevuto.');
        const senza = mount(OrdineDelGiorno, { props: { punti } });
        expect(senza.find('[data-campo="frase-riservato"]').exists()).toBe(false);
        // Una colonna sola quando non si chiedono le due.
        expect(mount(OrdineDelGiorno, { props: { punti, colonne: false } }).find('ol').classes()).not.toContain('md:columns-2');
    });

    test('mostra solo la frase pubblica del punto', () => {
        const punti = assembleaDiProva(990801).punti;
        const w = mount(OrdineDelGiorno, { props: { punti } });
        expect(w.find('[data-punto="6"] [data-campo="titolo"]').text()).toBe(punti[5].titolo);
    });
});
