// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le letture di fine anno di una voce, calcolate nella pagina mentre si scrivono: la stessa regola del server (`LettureDiFineAnno::calcola`), che resta
 * quella che decide al salvataggio. Il consumo è la lettura finale (`lettura`) meno quella iniziale (`lettura_iniziale`); dai consumi le percentuali
 * (consumo / consumo del contatore generale), una percentuale scritta vale com'è, al più una tabella «per differenza» (100 meno le altre); a due
 * decimali, con il resto del centesimo di punto sulla tabella per differenza o sull'ultima.
 *
 * Con `inizialeRichiesta` (quello che si sta per salvare) la finale vuole la sua iniziale; senza (le letture salvate prima che l'iniziale si
 * scrivesse) la finale senza iniziale è già il consumo. I casi comuni con il server: `tests/Fixtures/letture_di_fine_anno.json`.
 */

export type ModoLettura = 'lettura' | 'percentuale' | 'differenza'

export interface RigaLettura {
  tabella_id: number
  nome: string
  modo: ModoLettura
  lettura_iniziale: number | null
  lettura: number | null
  percentuale: number | null
}

/** Un campo ancora da scrivere: `tabella_id` nullo è il contatore generale. La frase è la stessa che sta fra gli errori. */
export interface CampoMancante {
  tabella_id: number | null
  campo: 'iniziale' | 'finale' | 'percentuale'
  frase: string
}

export interface EsitoLetture {
  percentuali: Record<number, number>
  errori: string[]
  /** Il consumo della tabella «per differenza», quando le altre sono tutte per lettura. */
  differenzaLettura: number | null
  /** Il consumo delle tabelle per lettura, dove si può dire. */
  consumi: Record<number, number>
  consumoGenerale: number | null
  mancanti: CampoMancante[]
}

const arrotonda = (v: number, cifre = 2) => Math.round(v * 10 ** cifre) / 10 ** cifre

/**
 * Un numero all'italiana, con il punto delle migliaia anche a quattro cifre («3.000», come il server) e senza decimali inutili: `toLocaleString('it-IT')`
 * scrive «3000», perché in italiano il separatore delle migliaia comincia dalle cinque cifre.
 */
export const numeroItaliano = (v: number, decimali = 3): string => {
  const [intera, frazione = ''] = Math.abs(arrotonda(v, decimali)).toFixed(decimali).split('.')
  const cifre = frazione.replace(/0+$/, '')

  return `${v < 0 ? '-' : ''}${intera.replace(/\B(?=(\d{3})+(?!\d))/g, '.')}${cifre ? `,${cifre}` : ''}`
}

/** «10.000 kWh». */
export const quantita = (v: number, unita = 'kWh') => `${numeroItaliano(v)} ${unita}`

/** «99,99 %». */
export const percento = (v: number) => `${numeroItaliano(v, 2)} %`

/** Un campo non scritto, o scritto con qualcosa che non è un numero. */
const scritto = (v: number | null): number | null => v === null || Number.isNaN(v) ? null : v

/** Finale meno iniziale, ai tre decimali delle letture; senza iniziale (le letture salvate prima) la finale è il consumo. */
const consumo = (iniziale: number | null, finale: number) => arrotonda(finale - (iniziale ?? 0), 3)

export function calcolaLetture(
  generale: number | null,
  righe: RigaLettura[],
  unita = 'kWh',
  generaleIniziale: number | null = null,
  inizialeRichiesta = true,
): EsitoLetture {
  const errori: string[] = []
  const mancanti: CampoMancante[] = []
  const consumi: Record<number, number> = {}
  const manca = (tabella_id: number | null, campo: CampoMancante['campo'], frase: string) => {
    mancanti.push({ tabella_id, campo, frase })
    errori.push(frase)
  }
  const nome = (r: RigaLettura) => `«${r.nome}»`
  const perDifferenza = righe.filter(r => r.modo === 'differenza')
  const conLettura = righe.filter(r => r.modo === 'lettura')
  if (perDifferenza.length > 1) {
    errori.push(`Al più una tabella si calcola «per differenza»: ${perDifferenza.map(nome).join(' e ')} lo sono tutte e due.`)
  }
  for (const r of righe) {
    if (r.modo === 'percentuale' && scritto(r.percentuale) === null) {
      manca(r.tabella_id, 'percentuale', `Manca la percentuale di ${nome(r)}: scrivila, o scegli «per differenza».`)
    }
    if (r.modo !== 'lettura') continue
    const iniziale = scritto(r.lettura_iniziale)
    const finale = scritto(r.lettura)
    if (inizialeRichiesta && iniziale === null) {
      manca(r.tabella_id, 'iniziale', `Manca la lettura iniziale di ${nome(r)}: scrivila, 0 se hai già il consumo.`)
    }
    if (finale === null) {
      manca(r.tabella_id, 'finale', `Manca la lettura finale di ${nome(r)}: scrivila, o scegli «per differenza».`)
    } else if (iniziale !== null && finale < iniziale) {
      errori.push(`La lettura finale di ${nome(r)}, ${quantita(finale, unita)}, è minore di quella iniziale, ${quantita(iniziale, unita)}: controlla le due letture.`)
    } else if (!inizialeRichiesta || iniziale !== null) {
      consumi[r.tabella_id] = consumo(iniziale, finale)
    }
  }

  const g = scritto(generale)
  const gi = scritto(generaleIniziale)
  const consumoGenerale = g !== null && (!inizialeRichiesta || gi !== null) && (gi === null || g >= gi) ? consumo(gi, g) : null
  if (conLettura.length > 0) {
    if (inizialeRichiesta && gi === null) {
      manca(null, 'iniziale', 'Manca la lettura iniziale del contatore generale: scrivila, 0 se hai già il consumo.')
    }
    if (g === null || (g <= 0 && !(gi !== null && gi > 0))) {
      manca(null, 'finale', 'Manca la lettura finale del contatore generale: senza, le letture delle tabelle non diventano percentuali.')
    } else if (gi !== null && g < gi) {
      errori.push(`La lettura finale del contatore generale, ${quantita(g, unita)}, è minore di quella iniziale, ${quantita(gi, unita)}: controlla le due letture.`)
    } else if (consumoGenerale !== null && consumoGenerale <= 0) {
      errori.push('Il contatore generale non ha consumo: la lettura finale è uguale a quella iniziale, e le letture delle tabelle non diventano percentuali.')
    }
  }

  const esito = (percentuali: Record<number, number>, quali: string[], differenzaLettura: number | null = null): EsitoLetture =>
    ({ percentuali, errori: quali, differenzaLettura, consumi, consumoGenerale, mancanti })
  if (errori.length > 0) return esito({}, errori)

  const cg = consumoGenerale ?? 0
  const sommaConsumi = arrotonda(Object.values(consumi).reduce((s, v) => s + v, 0), 3)
  if (conLettura.length > 0 && sommaConsumi > cg + 0.0005) {
    return esito({}, [`I consumi delle tabelle fanno ${quantita(sommaConsumi, unita)} e superano quello del contatore generale, ${quantita(cg, unita)}: controlla le letture.`])
  }

  const grezze: Record<number, number> = {}
  for (const r of righe) {
    if (r.modo === 'lettura') grezze[r.tabella_id] = 100 * consumi[r.tabella_id] / cg
    else if (r.modo === 'percentuale') grezze[r.tabella_id] = r.percentuale ?? 0
  }
  const altre = Object.values(grezze).reduce((s, v) => s + v, 0)
  let differenzaLettura: number | null = null
  if (perDifferenza.length === 1) {
    if (arrotonda(altre) > 100) {
      return esito({}, [`${nome(perDifferenza[0])} per differenza resterebbe sotto zero: le altre tabelle fanno già ${percento(altre)}.`])
    }
    grezze[perDifferenza[0].tabella_id] = 100 - altre
    if (conLettura.length === righe.length - 1) differenzaLettura = arrotonda(cg - sommaConsumi, 3)
  } else if (Math.abs(arrotonda(altre) - 100) > 0.0001) {
    const errore = conLettura.length > 0 && conLettura.length === righe.length && sommaConsumi < cg
      ? `I consumi delle tabelle fanno ${quantita(sommaConsumi, unita)}, quello del contatore generale ${quantita(cg, unita)}: ${quantita(cg - sommaConsumi, unita)} non sono di nessuna tabella. Scegli una tabella «per differenza», o controlla le letture.`
      : `Le percentuali fanno ${percento(altre)}, non 100 %: correggi una tabella, o scegline una «per differenza».`

    return esito({}, [errore])
  }

  const percentuali: Record<number, number> = {}
  for (const r of righe) percentuali[r.tabella_id] = arrotonda(grezze[r.tabella_id] ?? 0)
  const suDiLei = perDifferenza.length === 1 ? perDifferenza[0].tabella_id : righe[righe.length - 1].tabella_id
  const somma = Object.values(percentuali).reduce((s, v) => s + v, 0)
  percentuali[suDiLei] = Math.max(0, arrotonda(percentuali[suDiLei] + 100 - somma))

  return esito(percentuali, [], differenzaLettura)
}
