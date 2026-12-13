// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La finestra «Da quando valgono?» (Coda 956): quando cambiano i millesimi, i consumi o la divisione di una voce e c'è un esercizio non in corso, il
 * server non scrive e risponde con questa finestra, nel flash `da_quando`. La pagina la mostra; la scelta si rimanda con la stessa richiesta e `dal`.
 * Qui le funzioni pure: leggere la finestra dalla risposta, scrivere le cifre, tenere la scelta.
 */

export type ValoreDellaScelta = 'prossimo' | 'anche_terminato'

/**
 * Le cifre che una scelta cambia, per l'anno o per una stagione: il titolo dice di che cifra si parla e da che parte va, poi una riga per persona con la
 * cifra di prima e quella di dopo (già scritte dal server), e quante altre persone cambiano.
 */
export interface GruppoDiCifre {
  titolo: string
  righe: Array<{ nome: string; prima: string; dopo: string }>
  altre: string | null
}

export interface SceltaDellaFinestra {
  valore: ValoreDellaScelta
  titolo: string
  testo: string
  cifre?: GruppoDiCifre[]
  consigliata: boolean
}

export interface FinestraDaQuando {
  genere: 'millesimi' | 'consumi' | 'voce'
  titolo: string
  sottotitolo: string
  scelte: SceltaDellaFinestra[]
  predefinita: ValoreDellaScelta
  nota: string
}

/** La finestra nel flash della risposta, o null. Accetta la pagina di Inertia (`page.props.flash.da_quando`). */
export function leggiLaFinestra(page: any): FinestraDaQuando | null {
  const f = page?.props?.flash?.da_quando
  if (!f || typeof f !== 'object' || !Array.isArray(f.scelte) || f.scelte.length === 0) return null
  return f as FinestraDaQuando
}

/** La scelta già segnata quando la finestra si apre: «Dal 2027», o «Anche per il 2026» per i consumi. */
export function sceltaIniziale(finestra: FinestraDaQuando): ValoreDellaScelta {
  const esiste = finestra.scelte.some((s) => s.valore === finestra.predefinita)
  return esiste ? finestra.predefinita : finestra.scelte[0].valore
}

/** Le due scelte nell'ordine in cui si mostrano: quella segnata prima. */
export function scelteInOrdine(finestra: FinestraDaQuando): SceltaDellaFinestra[] {
  const prima = sceltaIniziale(finestra)
  return [...finestra.scelte].sort((a, b) => (a.valore === prima ? -1 : 0) - (b.valore === prima ? -1 : 0))
}

/**
 * La riga delle pagine (risposta di `perLaRiga`): una frase sola, con i pulsanti a destra. Per una tabella il server manda, per ogni anno già fatto, il
 * valore di OGNI unità (`valori`, già con i decimali della tabella e il punto) e quali sono diverse da oggi (`diversi`): la griglia ne fa una colonna in sola lettura.
 */
export interface RigaDaQuando {
  genere: 'millesimi' | 'consumi' | 'voce'
  nome: string | null
  righe: Array<{
    id: number
    nome: string
    approvato: boolean
    unita_diverse: number
    diversi: number[]
    valori: Record<string, string | null>
    prima?: string
    adesso?: string
  }>
  prossimo: string
  puo_usarli: boolean
  anni: string[]
}

/** «il 2026», «il 2025 e il 2026». */
function glianni(riga: RigaDaQuando): string {
  const nomi = riga.righe.map((r) => r.nome)
  return nomi.length === 1 ? `il ${nomi[0]}` : `il ${nomi.slice(0, -1).join(', il ')} e il ${nomi[nomi.length - 1]}`
}

/** La frase della riga: «Questi millesimi valgono dal 2027. Per il 2026 valgono quelli di prima: 2 unità sono diverse.» */
export function fraseDellaRiga(riga: RigaDaQuando): string {
  if (riga.genere === 'voce') {
    const r = riga.righe[0]
    return `Questa divisione vale dal ${riga.prossimo}. Per ${glianni(riga)} vale quella di prima. Prima: ${r.prima ?? ''}. Adesso: ${r.adesso ?? ''}.`
  }
  const cosa = riga.genere === 'consumi' ? 'consumi' : 'millesimi'
  const n = Math.max(...riga.righe.map((r) => r.unita_diverse))
  const unita = n === 1 ? '1 unità è diversa' : `${n} unità sono diverse`
  return `Questi ${cosa} valgono dal ${riga.prossimo}. Per ${glianni(riga)} valgono quelli di prima: ${unita}.`
}

/** Un anno approvato non cambia mai: se tutti gli anni della riga lo sono, e nessuna stagione è aperta, il gesto non c'è. */
export function haIlGesto(riga: RigaDaQuando): boolean {
  return riga.puo_usarli
}

/** Il valore di un'unità in un anno fatto, o «–» se in quell'anno l'unità non aveva la riga. */
export function valoreDellAnno(r: RigaDaQuando['righe'][number], immobileId: number | null | undefined): string {
  if (immobileId == null) return ''
  return r.valori[String(immobileId)] ?? '–'
}

/** L'unità ha un valore diverso da quello di oggi in almeno uno degli anni: la riga della griglia ha il fondo segnato. */
export function unitaDiversa(riga: RigaDaQuando | null | undefined, immobileId: number | null | undefined): boolean {
  if (!riga || immobileId == null) return false
  return riga.righe.some((r) => r.diversi.includes(immobileId))
}

/** Sul telefono la colonna non c'è: la cifra sta sotto il nome, «2026: 100.00». */
export function cifreDelTelefono(riga: RigaDaQuando | null | undefined, immobileId: number | null | undefined): string[] {
  if (!riga || riga.genere === 'voce') return []
  return riga.righe.map((r) => `${r.nome}: ${valoreDellAnno(r, immobileId)}`)
}

/** L'etichetta del pulsante che nasconde o mostra la colonna: «Nascondi il 2026» / «Mostra il 2026». */
export function etichettaDelNascondi(riga: RigaDaQuando, mostra: boolean): string {
  return `${mostra ? 'Nascondi' : 'Mostra'} ${glianni(riga)}`
}
