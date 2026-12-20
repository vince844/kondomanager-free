// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Badge e card uguali in tutte le pagine della grafica nuova (decisione 997, 04/12/2026).
 *
 * - Il badge è uno solo, `BadgeElenco`: alto 22 px, peso 500, angoli `rounded-md`; il colore lo dà il tono (o una classe passata da fuori).
 * - Il «⋯» delle card è di 30 px, come i pulsanti della pagina (`CLASSE_MENU_CARD`).
 * - Una guardia sui file delle card, degli elenchi e delle schede: nessun badge scritto a mano con le classi di una volta
 *   (`rounded-md border … px-2 py-0.5 text-xs`), nessun «⋯» di 32 px (`size-8 cursor-pointer`).
 * - Accanto al nome del condominio non c'è più l'icona del palazzo: il nome sta in un badge bianco. Le card dei condomìni non hanno più
 *   l'icona quadrata (decisione 999); resta solo quella in testa ai due cassetti dei condomìni, che non sta accanto a un nome, e quella del
 *   riquadro tratteggiato di uno stato vuoto, come nell'elenco dei condomini (le Finanze della dashboard, decisione 1054 (5)).
 *
 * Che cosa non copre: le pagine del gestionale, delle impostazioni e delle assemblee, che non sono ancora nella grafica nuova.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';
import BadgeCondomini from '@/components/BadgeCondomini.vue';
import BadgeElenco from '@/components/BadgeElenco.vue';
import CassettoCondomini from '@/components/CassettoCondomini.vue';
import { CLASSE_MENU_CARD } from '@/lib/cardElenco';
import { ancoraVecchio } from '@/lib/cartelleAncoraVecchie';

const radice = resolve(__dirname, '..');

const FILE_DELLE_CARD = [
    'components/allegati/CardAllegatoStudio.vue',
    'components/anagrafiche/CardAnagraficaStudio.vue',
    'components/anagrafiche/CardDocumentoPersona.vue',
    'components/anagrafiche/CassettoCondominiPersona.vue',
    'components/anagrafiche/TestaSchedaAnagrafica.vue',
    'components/buildings/CardCondominioStudio.vue',
    'components/commenti/CardCommentoStudio.vue',
    'components/comunicazioni/CardComunicazioneStudio.vue',
    'components/comunicazioni/CassettoDestinatariComunicazione.vue',
    'components/dashboard/SchedaMonitoraggioStudio.vue',
    'components/dashboard/SchedaScadenzeStudio.vue',
    'components/dashboard/SchedaStatisticheStudio.vue',
    'components/documenti/CardDocumentoStudio.vue',
    'components/eventi/CardEventoStudio.vue',
    'components/fornitori/CardDocumentoFornitore.vue',
    'components/fornitori/CardFornitoreStudio.vue',
    'components/fornitori/CassettoReferentiFornitore.vue',
    'components/fornitori/TestaSchedaFornitore.vue',
    'components/inbox/RigaDelCompito.vue',
    'components/inviti/CardInvito.vue',
    'components/inviti/CassettoEsitoInvio.vue',
    'components/moderazione/BarraFiltriModerazione.vue',
    'components/ruoli/PermessiScelti.vue',
    'components/segnalazioni/CardSegnalazioneStudio.vue',
    'components/segnalazioni/CassettoPersoneSegnalazione.vue',
    'components/utenti/CardUtente.vue',
    'components/utenti/FinestraPermessi.vue',
    'pages/anagrafiche/AnagraficheList.vue',
    'pages/anagrafiche/AnagraficheView.vue',
    'pages/comunicazioni/ComunicazioniView.vue',
    'pages/documenti/DocumentiList.vue',
    'pages/eventi/EventiList.vue',
    'pages/fornitori/FornitoreSituazioneDebitoria.vue',
    'pages/fornitori/FornitoriList.vue',
    'pages/fornitori/FornitoriView.vue',
    'pages/fornitori/anagrafiche/AnagraficheList.vue',
    'pages/fornitori/documenti/DocumentiEdit.vue',
    'pages/fornitori/documenti/DocumentiNew.vue',
    'pages/permessi/ElencoPermessi.vue',
    'pages/ruoli/ElencoRuoli.vue',
    'pages/segnalazioni/SegnalazioniView.vue',
    'pages/utenti/ElencoUtenti.vue',
];

// L'icona del palazzo resta solo dove non sta accanto al nome di un condominio.
const ICONA_DEL_PALAZZO_AMMESSA = [
    'components/anagrafiche/CassettoCondominiPersona.vue',
    'components/comunicazioni/CassettoDestinatariComunicazione.vue',
];

// Le card delle cartelle ancora nella grafica di prima restano fuori fino alla loro tappa della beta.5 (`lib/cartelleAncoraVecchie.ts`).
const CARD_DA_CONTROLLARE = FILE_DELLE_CARD.filter((f) => !ancoraVecchio(f));

const BADGE_A_MANO = /rounded-md border[^"'`]*px-2[^"'`]*(py-0\.5|h-6)[^"'`]*text-xs|text-xs[^"'`]*rounded-md border[^"'`]*px-2 (py-0\.5|h-6)/;

const leggi = (file: string) => readFileSync(resolve(radice, file), 'utf8');

describe('BadgeElenco — un badge solo', () => {
    test('alto 22 px, peso 500, angoli rounded-md, mai una pillola', () => {
        const w = mount(BadgeElenco, { slots: { default: 'Aperta' } });
        const classi = w.classes();
        expect(w.element.tagName).toBe('SPAN');
        expect(classi).toEqual(expect.arrayContaining(['h-[22px]', 'font-medium', 'rounded-md', 'border', 'px-2', 'text-xs']));
        expect(classi).not.toContain('rounded-full');
        expect(classi).not.toContain('font-semibold');
        expect(w.text()).toBe('Aperta');
    });

    test('il tono bianco è quello del condominio; una classe da fuori vince sul tono', () => {
        const bianco = mount(BadgeElenco, { props: { tono: 'bianco' }, slots: { default: 'Condominio Aurora' } });
        expect(bianco.classes()).toEqual(expect.arrayContaining(['bg-card', 'text-foreground', 'border-border']));

        const fuori = mount(BadgeElenco, { props: { tono: 'neutro' }, attrs: { class: 'bg-emerald-50 text-emerald-800' }, slots: { default: 'Pagata' } });
        expect(fuori.classes()).toEqual(expect.arrayContaining(['bg-emerald-50', 'text-emerald-800']));
        expect(fuori.classes()).not.toContain('bg-muted/60');
        expect(fuori.classes()).not.toContain('text-muted-foreground');
    });

    test('può essere un pulsante, con i suoi attributi e il clic', async () => {
        const w = mount(BadgeElenco, { props: { as: 'button', tono: 'bianco' }, attrs: { type: 'button', 'data-apri-destinatari': '' }, slots: { default: '3 condomìni' } });
        expect(w.element.tagName).toBe('BUTTON');
        expect(w.attributes('type')).toBe('button');
        expect(w.attributes()).toHaveProperty('data-apri-destinatari');
        await w.trigger('click');
        expect(w.emitted()).toHaveProperty('click');
    });

    test('i condomìni di una card: uno in un badge bianco; più di uno, il primo e «+N», che apre il cassetto con tutti (decisione 1003)', async () => {
        const uno = mount(BadgeCondomini, { props: { nomi: ['Condominio Aurora'] } });
        expect(uno.findAll('[data-badge-condominio]').map((b) => b.text())).toEqual(['Condominio Aurora']);
        expect(uno.find('[data-badge-condominio]').classes()).toContain('bg-card');
        expect(uno.find('[data-apri-condomini]').exists()).toBe(false);
        expect(uno.findComponent(CassettoCondomini).exists()).toBe(false);

        const tre = mount(BadgeCondomini, { props: { nomi: ['Aurora', 'Borea', 'Zefiro'], titolo: "Condomini dell'allegato", sottotitolo: 'foto.png' } });
        const pulsante = tre.get('[data-apri-condomini]');
        expect(pulsante.element.tagName).toBe('BUTTON');
        expect(pulsante.text().replace(/\s+/g, '')).toBe('Aurora+2');
        expect(pulsante.classes()).toContain('bg-card');
        const cassetto = tre.getComponent(CassettoCondomini);
        expect(cassetto.props('open')).toBe(false);
        await pulsante.trigger('click');
        expect(cassetto.props()).toMatchObject({ open: true, titolo: "Condomini dell'allegato", sottotitolo: 'foto.png', nomi: ['Aurora', 'Borea', 'Zefiro'] });

        expect(mount(BadgeCondomini, { props: { nomi: [] } }).html()).not.toContain('<span');
    });

    test('il «⋯» delle card è di 30 px', () => {
        expect(CLASSE_MENU_CARD.split(' ')).toContain('size-[30px]');
    });
});

describe.skipIf(CARD_DA_CONTROLLARE.length === 0)('Guardia — nessun badge scritto a mano nelle card della grafica nuova', () => {
    test.each(CARD_DA_CONTROLLARE)('%s', (file) => {
        const testo = leggi(file);
        const righe = testo.split('\n');
        const aMano = righe.map((r, i) => (BADGE_A_MANO.test(r) ? `${i + 1}: ${r.trim()}` : null)).filter(Boolean);
        expect(aMano, 'badge con le classi di una volta: si usa <BadgeElenco>').toEqual([]);
        expect(testo, '«⋯» di 32 px: si usa CLASSE_MENU_CARD').not.toMatch(/size-8 cursor-pointer/);
    });
});

// Le righe con il palazzo fuori dal riquadro tratteggiato di uno stato vuoto (`border-dashed` nelle tre righe prima): lì non sta accanto a un nome.
const palazziFuoriDalloStatoVuoto = (testo: string) => {
    const righe = testo.split('\n');

    return righe
        .map((riga, i) =>
            /<Building2\b/.test(riga) && !righe.slice(Math.max(0, i - 3), i).some((prima) => prima.includes('border-dashed')) ? `${i + 1}: ${riga.trim()}` : null,
        )
        .filter(Boolean);
};

describe('Guardia — il nome del condominio senza l\'icona del palazzo', () => {
    test.each(CARD_DA_CONTROLLARE.filter((f) => !ICONA_DEL_PALAZZO_AMMESSA.includes(f)))('%s', (file) => {
        expect(palazziFuoriDalloStatoVuoto(leggi(file))).toEqual([]);
    });

    test('la guardia prende il palazzo accanto a un nome e lascia quello dello stato vuoto', () => {
        const accantoAlNome = '<span class="flex items-center gap-1">\n    <Building2 class="size-3.5" />\n    {{ voce.condominio }}\n</span>';
        const statoVuoto = '<div class="rounded-xl border border-dashed border-border">\n    <div class="flex size-11 items-center">\n        <Building2 class="size-5" aria-hidden="true" />';

        expect(palazziFuoriDalloStatoVuoto(accantoAlNome)).toEqual(['2: <Building2 class="size-3.5" />']);
        expect(palazziFuoriDalloStatoVuoto(statoVuoto)).toEqual([]);
    });
});
