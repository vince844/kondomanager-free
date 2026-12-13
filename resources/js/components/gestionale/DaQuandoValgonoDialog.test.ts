// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La finestra «Da quando valgono?» e la riga «Il 2026 ha i suoi millesimi» (Coda 956): le due scelte con le cifre per persona, la scelta già segnata
 * (consumi: «Anche per il 2026»), «Annulla» che non manda niente, e la riga che con il 2026 approvato si legge senza il gesto.
 *
 * Che cosa non copre: le cifre sono quelle che il server calcola (le prove sono nel test Pest); qui si guarda che la pagina le mostri e rimandi la scelta.
 */
import { afterEach, describe, expect, test } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import DaQuandoValgonoDialog from '@/components/gestionale/DaQuandoValgonoDialog.vue';
import DaQuandoRiga from '@/components/gestionale/DaQuandoRiga.vue';
import { euroFermo } from '@/lib/euroFermo';
import {
  cifreDelTelefono,
  etichettaDelNascondi,
  fraseDellaRiga,
  haIlGesto,
  leggiLaFinestra,
  sceltaIniziale,
  scelteInOrdine,
  unitaDiversa,
  valoreDellAnno,
  type FinestraDaQuando,
  type RigaDaQuando,
} from '@/lib/gestionale/daQuando/daQuando';

afterEach(() => { document.body.innerHTML = ''; });

const millesimi = (): FinestraDaQuando => ({
  genere: 'millesimi',
  titolo: 'Da quando valgono i nuovi millesimi?',
  sottotitolo: 'Tabella «Riscaldamento». Il 2026 è terminato e non è ancora approvato.',
  predefinita: 'prossimo',
  nota: 'Le rate già chieste non cambiano. Un anno approvato non cambia mai.',
  scelte: [
    { valore: 'prossimo', titolo: 'Dal 2027', testo: 'Il 2026 si divide ancora con i millesimi di prima.', consigliata: true},
    {
      valore: 'anche_terminato', titolo: 'Anche per il 2026', consigliata: false,
      testo: 'È la correzione di un errore.',
      cifre: [
        { titolo: 'Conguaglio 2026', altre: 'Cambia anche per un\'altra persona.', righe: [
          { nome: 'Rossi', prima: 'da versare € 50,00', dopo: 'da versare € 250,00' }, { nome: 'Bianchi', prima: 'da versare € 100,00', dopo: 'a credito € 100,00' }] },
        { titolo: 'Conguaglio del riscaldamento 2026/27, nel rendiconto 2027, a credito', altre: null, righe: [{ nome: 'Rossi', prima: '€ 1.200,00', dopo: '€ 1.000,00' }] },
      ],
    },
  ],
});

const consumi = (): FinestraDaQuando => {
  const f = millesimi();
  return { ...f, genere: 'consumi', titolo: 'Da quando valgono i nuovi consumi?', predefinita: 'anche_terminato', scelte: [f.scelte[1], f.scelte[0]].map((s, i) => ({ ...s, consigliata: i === 0 })) };
};

describe('le cifre della finestra', () => {
  test('la scelta già segnata: «Dal 2027» per i millesimi, «Anche per il 2026» per i consumi, che viene per prima', () => {
    expect(sceltaIniziale(millesimi())).toBe('prossimo');
    expect(sceltaIniziale(consumi())).toBe('anche_terminato');
    expect(scelteInOrdine(consumi())[0].valore).toBe('anche_terminato');
    expect(scelteInOrdine(millesimi())[0].valore).toBe('prossimo');
  });

  test('la finestra si legge dal flash della pagina, e senza flash non c\'è', () => {
    expect(leggiLaFinestra({ props: { flash: { da_quando: millesimi() } } })?.titolo).toBe('Da quando valgono i nuovi millesimi?');
    expect(leggiLaFinestra({ props: { flash: {} } })).toBeNull();
    expect(leggiLaFinestra({ props: { flash: { da_quando: { scelte: [] } } } })).toBeNull();
  });
});

describe('le cifre di una scelta', () => {
  test('fra il segno dell\'euro e la cifra non si va a capo', () => {
    expect(euroFermo('Il conguaglio 2026 di Rossi resta € 1.000,00.')).toBe('Il conguaglio 2026 di Rossi resta €\u00a01.000,00.');
  });
});

describe('la finestra', () => {
  test('mostra le due scelte, le cifre di Rossi e di Bianchi e la nota; «Dal 2027» è segnata e consigliata', async () => {
    mount(DaQuandoValgonoDialog, { props: { finestra: millesimi() }, attachTo: document.body });
    await flushPromises();
    const testo = (document.body.textContent ?? '').replace(/\u00a0/g, ' ');
    expect(testo).toContain('Da quando valgono i nuovi millesimi?');
    expect(testo).toContain('Dal 2027');
    expect(testo).toContain('Anche per il 2026');
    // Le cifre in righe, sotto la scelta che le cambia: un gruppo per l'anno e uno per la stagione, una riga per persona.
    const gruppi = Array.from(document.body.querySelectorAll('[data-testid=da-quando-cifre]')).map((g) => (g.textContent ?? '').replace(/[\s\u00a0]+/g, ' ').trim());
    expect(gruppi).toHaveLength(2);
    expect(gruppi[0]).toBe('Conguaglio 2026Rossida versare € 50,00 →, poida versare € 250,00Bianchida versare € 100,00 →, poia credito € 100,00Cambia anche per un\'altra persona.');
    expect(gruppi[1]).toBe('Conguaglio del riscaldamento 2026/27, nel rendiconto 2027, a creditoRossi€ 1.200,00 →, poi€ 1.000,00');
    expect(testo).toContain('Un anno approvato non cambia mai.');
    expect(testo.match(/Consigliata/g)?.length).toBe(1);
    const radio = Array.from(document.body.querySelectorAll('input[type=radio]')) as HTMLInputElement[];
    expect(radio.find((r) => r.checked)?.value).toBe('prossimo');
  });

  test('«Salva» manda la scelta fatta; per i consumi parte da «Anche per il 2026»', async () => {
    const w = mount(DaQuandoValgonoDialog, { props: { finestra: consumi() }, attachTo: document.body });
    await flushPromises();
    const salva = Array.from(document.body.querySelectorAll('button')).find((b) => b.textContent?.trim() === 'Salva') as HTMLButtonElement;
    salva.click();
    await flushPromises();
    expect(w.emitted('scelta')?.[0]).toEqual(['anche_terminato']);

    const dopo = Array.from(document.body.querySelectorAll('input[type=radio]')).find((r) => (r as HTMLInputElement).value === 'prossimo') as HTMLInputElement;
    dopo.click();
    await flushPromises();
    (Array.from(document.body.querySelectorAll('button')).find((b) => b.textContent?.trim() === 'Salva') as HTMLButtonElement).click();
    expect(w.emitted('scelta')?.[1]).toEqual(['prossimo']);
  });

  test('«Annulla» non manda nessuna scelta: dice solo che si è annullato', async () => {
    const w = mount(DaQuandoValgonoDialog, { props: { finestra: millesimi() }, attachTo: document.body });
    await flushPromises();
    (Array.from(document.body.querySelectorAll('button')).find((b) => b.textContent?.trim() === 'Annulla') as HTMLButtonElement).click();
    await flushPromises();
    expect(w.emitted('annulla')).toHaveLength(1);
    expect(w.emitted('scelta')).toBeUndefined();
  });

  test('senza finestra non c\'è niente a video', async () => {
    mount(DaQuandoValgonoDialog, { props: { finestra: null }, attachTo: document.body });
    await flushPromises();
    expect(document.body.textContent ?? '').not.toContain('Da quando valgono');
  });
});

const riga = (approvato: boolean, puo: boolean): RigaDaQuando => ({
  genere: 'millesimi', nome: 'Riscaldamento', prossimo: '2027', puo_usarli: puo, anni: puo ? ['2026'] : [],
  righe: [{ id: 1, nome: '2026', approvato, unita_diverse: 2, diversi: [4, 5], valori: { '3': '150.00', '4': '100.00', '5': '200.00' } }],
});

describe('la riga «Questi millesimi valgono dal 2027»', () => {
  test('una frase sola, e i valori dell\'anno per ogni unità', () => {
    expect(fraseDellaRiga(riga(false, true))).toBe('Questi millesimi valgono dal 2027. Per il 2026 valgono quelli di prima: 2 unità sono diverse.');
    expect(valoreDellAnno(riga(false, true).righe[0], 4)).toBe('100.00');
    expect(valoreDellAnno(riga(false, true).righe[0], 99)).toBe('–');
    expect(unitaDiversa(riga(false, true), 4)).toBe(true);
    expect(unitaDiversa(riga(false, true), 3)).toBe(false);
    expect(cifreDelTelefono(riga(false, true), 4)).toEqual(['2026: 100.00']);
    expect(etichettaDelNascondi(riga(false, true), true)).toBe('Nascondi il 2026');
    expect(etichettaDelNascondi(riga(false, true), false)).toBe('Mostra il 2026');
    expect(haIlGesto(riga(false, true))).toBe(true);
    expect(haIlGesto(riga(true, false))).toBe(false);
  });

  test('con due anni la frase li nomina tutti e due, e la cifra del telefono ha una riga per anno', () => {
    const due = riga(false, true);
    due.righe.push({ id: 2, nome: '2025', approvato: false, unita_diverse: 1, diversi: [4], valori: { '4': '90.00' } });
    expect(fraseDellaRiga(due)).toContain('Per il 2026 e il 2025 valgono quelli di prima: 2 unità sono diverse.');
    expect(cifreDelTelefono(due, 4)).toEqual(['2026: 100.00', '2025: 90.00']);
  });

  test('la riga è una frase con i pulsanti a destra, senza titolo né tabellina, nel riquadro neutro', () => {
    const w = mount(DaQuandoRiga, { props: { riga: riga(false, true), url: '/usa' } });
    expect(w.text()).toContain('Questi millesimi valgono dal 2027.');
    expect(w.find('table').exists()).toBe(false);
    expect(w.text()).not.toContain('ha i suoi millesimi');
    expect(w.text()).toContain('Nascondi il 2026');
    expect(w.text()).toContain('Usa questi anche per il 2026');
    expect(w.html()).not.toContain('sky-');
    expect(w.html()).toContain('rounded-md');
  });

  test('con il 2026 approvato la frase c\'è, la colonna resta e il pulsante «Usa» no', () => {
    const w = mount(DaQuandoRiga, { props: { riga: riga(true, false), url: '/usa' } });
    expect(w.text()).toContain('Questi millesimi valgono dal 2027.');
    expect(w.text()).toContain('Nascondi il 2026');
    expect(w.text()).not.toContain('Usa questi anche');
  });

  test('«Nascondi il 2026» manda il valore nuovo al padre, e la frase resta con «Mostra il 2026»', async () => {
    const w = mount(DaQuandoRiga, { props: { riga: riga(false, true), url: '/usa', mostra: true } });
    await w.get('[data-testid=da-quando-nascondi]').trigger('click');
    expect(w.emitted('update:mostra')?.[0]).toEqual([false]);
    await w.setProps({ mostra: false });
    expect(w.text()).toContain('Mostra il 2026');
    expect(w.text()).toContain('Questi millesimi valgono dal 2027.');
  });

  test('per la voce: la frase dice prima e adesso, e non c\'è il pulsante della colonna', () => {
    const voce: RigaDaQuando = { genere: 'voce', nome: 'Ascensore', prossimo: '2027', puo_usarli: true, anni: ['2026'],
      righe: [{ id: 1, nome: '2026', approvato: false, unita_diverse: 0, diversi: [], valori: {}, prima: '«Proprietà» 60 %', adesso: '«Proprietà» 50 %' }] };
    expect(fraseDellaRiga(voce)).toBe('Questa divisione vale dal 2027. Per il 2026 vale quella di prima. Prima: «Proprietà» 60 %. Adesso: «Proprietà» 50 %.');
    const w = mount(DaQuandoRiga, { props: { riga: voce, url: '/usa' } });
    expect(w.text()).not.toContain('Nascondi');
  });
});
