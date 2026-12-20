<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La firma disegnata (decisione 1039): una finestra con un riquadro bianco, come la carta, dove si firma con il dito; al computer con il mouse o il
 * trackpad, con la penna anche con la pressione. «Ricomincia» cancella, «Usa questa firma» la consegna a chi apre la finestra come un file PNG.
 *
 * Il PNG ha lo sfondo trasparente, è ritagliato attorno alla firma e ha il lato lungo di 1.000 pixel: la misura a cui il server riduce le firme
 * caricate (`ImmagineDiStampa::LATO_MASSIMO`), così non scatta la richiesta di caricarla di nuovo. Il server non sa che è disegnata: è il file
 * di sempre, con le regole di sempre. Resta un'immagine della firma, come quella caricata: non è una firma digitale.
 *
 * I tratti si tengono come punti (in pixel della pagina, con lo spessore di ogni punto) e si ridisegnano: sul riquadro quando cambia misura (il
 * telefono girato), e nel PNG alla scala del file, così la firma resta netta anche se è stata fatta piccola.
 */
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { Check, RotateCcw, X } from 'lucide-vue-next'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'

const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ (e: 'update:open', aperta: boolean): void; (e: 'firma', file: File): void }>()

/** Il lato lungo del PNG: quello delle firme caricate, dopo la riduzione del server. */
const LATO_DELLA_FIRMA = 1000
/** L'inchiostro: un blu scuro da penna. */
const INCHIOSTRO = '#1e2a5e'
const SPESSORE_MASSIMO = 3.2
const SPESSORE_MINIMO = 1.3
const MARGINE = 6

type Punto = { x: number; y: number; w: number; t: number }

const riquadro = ref<HTMLDivElement | null>(null)
const tela = ref<HTMLCanvasElement | null>(null)
const tratti: Punto[][] = []
const quantiTratti = ref(0)
const vuota = computed(() => quantiTratti.value === 0)
let corrente: Punto[] | null = null
let osservatore: ResizeObserver | null = null
let inAttesa = 0

const PULSANTE_CHIARO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-50 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700'
const PULSANTE_NERO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200'

/** Un tratto: un punto solo è un puntino; altrimenti curve fra i punti di mezzo, ognuna con lo spessore dei suoi due punti. */
function disegnaTratto(ctx: CanvasRenderingContext2D, punti: Punto[]) {
  ctx.fillStyle = INCHIOSTRO
  ctx.strokeStyle = INCHIOSTRO
  ctx.lineCap = 'round'
  ctx.lineJoin = 'round'
  if (punti.length === 1) {
    ctx.beginPath()
    ctx.arc(punti[0].x, punti[0].y, punti[0].w / 2, 0, Math.PI * 2)
    ctx.fill()
    return
  }
  let da = { x: punti[0].x, y: punti[0].y }
  for (let i = 1; i < punti.length; i++) {
    const p = punti[i - 1]
    const q = punti[i]
    const a = i === punti.length - 1 ? { x: q.x, y: q.y } : { x: (p.x + q.x) / 2, y: (p.y + q.y) / 2 }
    ctx.beginPath()
    ctx.lineWidth = (p.w + q.w) / 2
    ctx.moveTo(da.x, da.y)
    ctx.quadraticCurveTo(p.x, p.y, a.x, a.y)
    ctx.stroke()
    da = a
  }
}

function contesto(): CanvasRenderingContext2D | null {
  return tela.value?.getContext('2d') ?? null
}

/** Tutti i tratti da capo: lo stesso disegno del PNG, sul riquadro. */
function ridisegna() {
  const c = tela.value
  const ctx = contesto()
  if (!c || !ctx) return
  const densita = window.devicePixelRatio || 1
  ctx.setTransform(densita, 0, 0, densita, 0, 0)
  ctx.clearRect(0, 0, c.width / densita, c.height / densita)
  for (const t of tratti) disegnaTratto(ctx, t)
}

/** Il riquadro alla sua misura, nitido sugli schermi densi, con i tratti di prima. */
function ridimensiona() {
  const c = tela.value
  const r = riquadro.value
  if (!c || !r) return
  const densita = window.devicePixelRatio || 1
  c.width = Math.max(1, Math.round(r.clientWidth * densita))
  c.height = Math.max(1, Math.round(r.clientHeight * densita))
  ridisegna()
}

/** Lo spessore: con la penna dalla pressione; con il dito e il mouse dalla velocità, più sottile quando si va veloci, come l'inchiostro. */
function spessore(e: PointerEvent, prima: Punto | undefined, x: number, y: number, t: number): number {
  if (e.pointerType === 'pen' && e.pressure > 0) return SPESSORE_MINIMO + e.pressure * (SPESSORE_MASSIMO - SPESSORE_MINIMO)
  if (!prima) return (SPESSORE_MASSIMO + SPESSORE_MINIMO) / 2 + 0.4
  const velocita = Math.hypot(x - prima.x, y - prima.y) / Math.max(1, t - prima.t)
  const voluto = Math.min(SPESSORE_MASSIMO, Math.max(SPESSORE_MINIMO, SPESSORE_MASSIMO - velocita * 0.9))

  return prima.w * 0.65 + voluto * 0.35
}

function punto(e: PointerEvent): Punto {
  const r = tela.value!.getBoundingClientRect()
  const x = e.clientX - r.left
  const y = e.clientY - r.top
  const t = e.timeStamp || performance.now()

  return { x, y, t, w: spessore(e, corrente?.at(-1), x, y, t) }
}

function comincia(e: PointerEvent) {
  if (e.button !== 0 && e.pointerType === 'mouse') return
  e.preventDefault()
  // Il dito che esce dal riquadro continua il tratto; un puntatore che il browser non conosce più non lo ferma.
  try { tela.value?.setPointerCapture?.(e.pointerId) } catch { /* il tratto va avanti senza */ }
  corrente = [punto(e)]
  tratti.push(corrente)
  quantiTratti.value = tratti.length
  ridisegna()
}

function continua(e: PointerEvent) {
  if (!corrente) return
  e.preventDefault()
  const eventi = typeof e.getCoalescedEvents === 'function' ? e.getCoalescedEvents() : []
  for (const ev of eventi.length ? eventi : [e]) {
    const p = punto(ev)
    const ultimo = corrente.at(-1)!
    if (Math.hypot(p.x - ultimo.x, p.y - ultimo.y) < 0.8) continue
    corrente.push(p)
  }
  if (!inAttesa) inAttesa = requestAnimationFrame(() => { inAttesa = 0; ridisegna() })
}

function finisce() {
  if (!corrente) return
  corrente = null
  ridisegna()
}

function ricomincia() {
  tratti.length = 0
  corrente = null
  quantiTratti.value = 0
  ridimensiona()
}

/** Il PNG: ritagliato attorno ai tratti, con un margine, il lato lungo a 1.000 pixel, lo sfondo trasparente. */
async function usa() {
  if (vuota.value) return
  const punti = tratti.flat()
  const minX = Math.min(...punti.map((p) => p.x - p.w)) - MARGINE
  const minY = Math.min(...punti.map((p) => p.y - p.w)) - MARGINE
  const maxX = Math.max(...punti.map((p) => p.x + p.w)) + MARGINE
  const maxY = Math.max(...punti.map((p) => p.y + p.w)) + MARGINE
  const scala = LATO_DELLA_FIRMA / Math.max(maxX - minX, maxY - minY)
  const foglio = document.createElement('canvas')
  foglio.width = Math.max(1, Math.min(LATO_DELLA_FIRMA, Math.round((maxX - minX) * scala)))
  foglio.height = Math.max(1, Math.min(LATO_DELLA_FIRMA, Math.round((maxY - minY) * scala)))
  const ctx = foglio.getContext('2d')
  if (!ctx) return
  ctx.setTransform(scala, 0, 0, scala, -minX * scala, -minY * scala)
  for (const t of tratti) disegnaTratto(ctx, t)
  const blob = await new Promise<Blob | null>((fatto) => foglio.toBlob(fatto, 'image/png'))
  if (!blob) return
  emit('firma', new File([blob], 'firma-disegnata.png', { type: 'image/png' }))
  emit('update:open', false)
}

// A ogni apertura un riquadro bianco; mentre è aperta, segue la misura della finestra.
watch(() => props.open, async (aperta) => {
  osservatore?.disconnect()
  osservatore = null
  if (!aperta) return
  tratti.length = 0
  corrente = null
  quantiTratti.value = 0
  await nextTick()
  ridimensiona()
  if (riquadro.value && typeof ResizeObserver !== 'undefined') {
    osservatore = new ResizeObserver(() => ridimensiona())
    osservatore.observe(riquadro.value)
  }
}, { immediate: true })

onBeforeUnmount(() => {
  osservatore?.disconnect()
  if (inAttesa) cancelAnimationFrame(inAttesa)
})
</script>

<template>
  <Dialog :open="open" @update:open="(v: boolean) => emit('update:open', v)">
    <DialogContent class="top-[10vh] flex max-h-[80vh] translate-y-0 flex-col gap-0 p-0 sm:max-w-xl" data-testid="finestra-firma" @open-auto-focus.prevent>
      <DialogHeader class="border-b border-border px-4 pt-5 pb-4 sm:px-6 sm:pt-6 text-left">
        <DialogTitle>Disegna la firma</DialogTitle>
        <DialogDescription>Firma nel riquadro con il dito; al computer, con il mouse o il trackpad. Sulle stampe esce come la vedi, senza il bianco intorno.</DialogDescription>
      </DialogHeader>

      <div class="min-h-0 flex-1 overflow-y-auto px-4 py-4 sm:px-6 sm:py-5">
        <!-- Il riquadro è bianco anche nel tema scuro: è la carta. La riga e la croce dicono dove firmare; «Firma qui» sparisce al primo tratto. -->
        <div ref="riquadro" class="relative h-[200px] overflow-hidden rounded-lg border border-neutral-300 bg-white shadow-2xs sm:h-[220px] dark:border-border" data-testid="riquadro-firma">
          <div class="pointer-events-none absolute inset-x-6 bottom-[28%] flex items-end gap-2 border-b border-dashed border-neutral-300" aria-hidden="true">
            <span class="-mb-px pb-0.5 text-sm leading-none text-neutral-400">×</span>
          </div>
          <span v-if="vuota" class="pointer-events-none absolute inset-0 flex items-center justify-center text-sm text-neutral-400" data-testid="firma-qui">Firma qui</span>
          <canvas
            ref="tela"
            class="absolute inset-0 size-full cursor-crosshair touch-none select-none"
            aria-label="Riquadro della firma"
            data-testid="tela-firma"
            @pointerdown="comincia"
            @pointermove="continua"
            @pointerup="finisce"
            @pointercancel="finisce"
            @lostpointercapture="finisce"
          />
        </div>
        <p class="mt-2 text-[11px] text-muted-foreground">Al telefono, girato in orizzontale, il riquadro è più largo.</p>
      </div>

      <DialogFooter class="flex-row items-center gap-2 border-t border-border px-4 py-3 sm:px-6 sm:py-4">
        <button type="button" :class="[PULSANTE_CHIARO, 'mr-auto']" :disabled="vuota" data-testid="ricomincia-firma" @click="ricomincia">
          <RotateCcw class="size-3.5 shrink-0" aria-hidden="true" /> Ricomincia
        </button>
        <button type="button" :class="PULSANTE_NERO" :disabled="vuota" data-testid="usa-firma" @click="usa">
          <Check class="size-3.5 shrink-0" aria-hidden="true" /> Usa questa firma
        </button>
        <button type="button" :class="PULSANTE_CHIARO" data-testid="annulla-firma" @click="emit('update:open', false)"><X class="size-3.5 shrink-0" aria-hidden="true" /> Annulla</button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
