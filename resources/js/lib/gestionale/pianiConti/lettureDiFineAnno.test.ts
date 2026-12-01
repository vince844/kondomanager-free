// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le letture di fine anno calcolate nella pagina (`calcolaLetture`): il consumo è finale meno iniziale. I casi di
 * `tests/Fixtures/letture_di_fine_anno.json` sono gli stessi del server (`LettureDiFineAnnoCalcoloTest`): le stesse cifre e le stesse frasi.
 *
 * `mancanti` dice quali campi sono ancora da scrivere, ognuno con la sua frase (che è anche fra gli errori): la pagina li evidenzia senza leggere il testo.
 *
 * Cosa resta scoperto: il salvataggio (lo decide il server).
 */
import { describe, expect, test } from 'vitest'
import comuni from '../../../../../tests/Fixtures/letture_di_fine_anno.json'
import { calcolaLetture, type RigaLettura } from './lettureDiFineAnno'

const righe = (per: Partial<Record<number, Partial<RigaLettura>>> = {}): RigaLettura[] => [
  { tabella_id: 1, nome: 'Ascensore', modo: 'lettura', lettura_iniziale: 12000, lettura: 17000, percentuale: null, ...per[1] },
  { tabella_id: 2, nome: 'Impianto termico', modo: 'lettura', lettura_iniziale: 3000, lettura: 5000, percentuale: null, ...per[2] },
  { tabella_id: 3, nome: 'Luci scale', modo: 'differenza', lettura_iniziale: null, lettura: null, percentuale: null, ...per[3] },
]

describe('calcolaLetture, i casi comuni con il server', () => {
  test.each(comuni.casi)('$che_cosa', caso => {
    const esito = calcolaLetture(caso.generale, caso.righe as RigaLettura[], caso.unita, caso.generale_iniziale, caso.iniziale_richiesta)

    expect({
      percentuali: esito.percentuali, errori: esito.errori, differenza_lettura: esito.differenzaLettura, consumi: esito.consumi, consumo_generale: esito.consumoGenerale,
    }).toEqual(caso.attesi)
  })
})

describe('calcolaLetture', () => {
  test('senza dirlo, l\'iniziale è richiesta', () => {
    const esito = calcolaLetture(10000, righe({ 1: { lettura_iniziale: null } }))

    expect(esito.percentuali).toEqual({})
    expect(esito.errori).toEqual([
      'Manca la lettura iniziale di «Ascensore»: scrivila, 0 se hai già il consumo.',
      'Manca la lettura iniziale del contatore generale: scrivila, 0 se hai già il consumo.',
    ])
  })

  test('due tabelle per differenza', () => {
    expect(calcolaLetture(50000, righe({ 2: { modo: 'differenza' } }), 'kWh', 40000).errori[0]).toContain('Al più una tabella si calcola «per differenza»')
  })

  test('le percentuali scritte non vogliono il contatore generale', () => {
    const percentuali = righe({ 1: { modo: 'percentuale', percentuale: 40 }, 2: { modo: 'percentuale', percentuale: 20 }, 3: { modo: 'percentuale', percentuale: 39.99 } })

    expect(calcolaLetture(null, percentuali).errori).toEqual(['Le percentuali fanno 99,99 %, non 100 %: correggi una tabella, o scegline una «per differenza».'])
    expect(calcolaLetture(null, percentuali).mancanti).toEqual([])
  })

  test('i campi da scrivere: quale contatore e quale dei due, ognuno con la frase che è fra gli errori', () => {
    const esito = calcolaLetture(null, righe({ 1: { lettura_iniziale: null, lettura: null }, 2: { modo: 'percentuale', percentuale: Number.NaN } }))

    expect(esito.mancanti.map(m => [m.tabella_id, m.campo])).toEqual([[1, 'iniziale'], [1, 'finale'], [2, 'percentuale'], [null, 'iniziale'], [null, 'finale']])
    expect(esito.errori).toEqual(esito.mancanti.map(m => m.frase))
  })

  test('un testo che non è un numero è un campo da scrivere', () => {
    const esito = calcolaLetture(50000, righe({ 1: { lettura_iniziale: Number.NaN } }), 'kWh', Number.NaN)

    expect(esito.mancanti.map(m => [m.tabella_id, m.campo])).toEqual([[1, 'iniziale'], [null, 'iniziale']])
    expect(esito.consumi).toEqual({ 2: 2000 })
    expect(esito.consumoGenerale).toBeNull()
  })

  test('un contatore generale a zero è da scrivere; un errore che non è un campo vuoto non è fra i mancanti', () => {
    expect(calcolaLetture(0, righe(), 'kWh', 0).mancanti.map(m => [m.tabella_id, m.campo])).toEqual([[null, 'finale']])
    const esito = calcolaLetture(50000, righe({ 1: { lettura: null }, 2: { modo: 'differenza' } }), 'kWh', 40000)
    expect(esito.mancanti.map(m => m.tabella_id)).toEqual([1])
    expect(esito.errori).toHaveLength(2)
    expect(esito.errori[0]).toContain('Al più una tabella')
    expect(calcolaLetture(50000, righe({ 2: { lettura: 9000 } }), 'kWh', 40000).mancanti).toEqual([])
    expect(calcolaLetture(50000, righe({ 1: { lettura: 100 } }), 'kWh', 40000).mancanti).toEqual([])
  })
})
