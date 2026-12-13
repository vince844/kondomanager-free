<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra «Emetti le rate mai emesse» di «Approva il …» (1.13.0-beta.3, tappa 5, ritocchi): le rate che nessuno ha emesso, ognuna con la sua spunta, la data
 * di emissione e «Emetti N rate». Si emette nell'esercizio in corso (il nuovo), alla data scelta: la rata resta del vecchio anno e tiene la sua scadenza.
 *
 * - **È l'emissione della pagina del piano rate**, con la stessa rotta (`emetti_href` del piano) e gli stessi dati (`rate_ids`, `data_emissione`,
 *   `descrizione_personalizzata`, `invia_notifiche`, `acconti_da_scalare`): niente di nuovo nei conti.
 * - **La stessa domanda degli acconti da scalare** (`AccontiDaScalare`, decisione 1311) per ogni piano, con le rate scelte di quel piano.
 * - **Un piano alla volta:** le rate di piani diversi vanno con una richiesta ciascuna, di fila; se una si ferma, le altre non partono e la finestra dice perché.
 * - Finito, la finestra dice `emesse` e si chiude: la pagina rilegge le sue parti senza uscire. La finestra sta nella pagina, non nella carta, che sparisce appena l'ultima rata è emessa.
 * - Un avviso del server (nessuna rata andata a giornale: niente da portare) non è un fallimento, come nel piano rate: le rate di fila continuano, la finestra dice l'avviso e resta aperta.
 */
import { computed, reactive, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { Send, LoaderCircle } from 'lucide-vue-next';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Checkbox } from '@/components/ui/checkbox';
import CampoGiorno from '@/components/CampoGiorno.vue';
import AccontiDaScalare from '@/components/gestionale/pianiRate/AccontiDaScalare.vue';
import RifiutoEsercizioDaAprire from '@/components/gestionale/esercizi/RifiutoEsercizioDaAprire.vue';
import { CONTENUTO_LARGO, CORPO, GRUPPO, PIEDE, PULSANTI, TESTA, ARANCIO } from '@/components/assemblee/verbale/finestra';
import { euroConMeno } from '@/lib/gestionale/euroConMeno';
import { euro as euroIntero } from '@/lib/gestionale/fatture/fatturaRettificata';
import { fraseDaAprire } from '@/lib/gestionale/esercizi/esercizioDaAprire';
import { giornoItaliano, oggiDiRoma } from '@/lib/giorno';
import type { RataMaiEmessa } from '@/lib/gestionale/esercizi/approvazione';

const props = defineProps<{ open: boolean; anno: string; /** L'anno del nuovo esercizio: l'emissione si scrive lì. */ nuovo: string; condominioId: number; rate: RataMaiEmessa[] }>();
const emit = defineEmits<{ (e: 'update:open', aperta: boolean): void; (e: 'emesse'): void }>();

const euro = (c: number) => euroConMeno(c, euroIntero);
const PULSANTE_CHIARO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-50 dark:border-border';
const PULSANTE_NERO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';

const page = usePage<{ flash?: { message?: { type?: string; message?: string } } }>();

const scelte = ref<number[]>(props.rate.map((r) => r.rata_id));
const giorno = ref(oggiDiRoma());
/** Come nell'emissione del piano rate: accesa, le rate arrivano ai condòmini; spenta, restano da pubblicare. */
const visibili = ref(true);
const acconti = reactive<Record<number, number[]>>({});
const inCorso = ref(false);
const errori = ref<Record<string, string>>({});
const avviso = ref<string | null>(null);
/** L'avviso (non l'errore) del server dopo un'emissione riuscita. */
const noticeDelServer = ref<string | null>(null);

watch(() => props.open, (aperta) => {
    if (!aperta) return;
    scelte.value = props.rate.map((r) => r.rata_id);
    giorno.value = oggiDiRoma();
    visibili.value = true;
    errori.value = {};
    avviso.value = null;
    noticeDelServer.value = null;
});

const tutte = computed(() => props.rate.length > 0 && scelte.value.length === props.rate.length);
const alcune = computed(() => scelte.value.length > 0 && !tutte.value);
const alterna = (id: number, si: boolean) => { scelte.value = si ? [...new Set([...scelte.value, id])] : scelte.value.filter((x) => x !== id); };
const alternaTutte = (si: boolean) => { scelte.value = si ? props.rate.map((r) => r.rata_id) : []; };

/** Le rate scelte, un gruppo per piano: ogni piano ha la sua rotta e la sua domanda degli acconti. */
const gruppi = computed(() => {
    const per = new Map<number, { piano_rate_id: number; piano: string; emetti_href: string; acconti_href: string; rate_ids: number[] }>();
    for (const r of props.rate) {
        if (!scelte.value.includes(r.rata_id)) continue;
        const g = per.get(r.piano_rate_id) ?? { piano_rate_id: r.piano_rate_id, piano: r.piano, emetti_href: r.emetti_href, acconti_href: r.acconti_href, rate_ids: [] };
        g.rate_ids.push(r.rata_id);
        per.set(r.piano_rate_id, g);
    }

    return [...per.values()];
});
const pulsante = computed(() => (scelte.value.length === 1 ? 'Emetti 1 rata' : `Emetti ${scelte.value.length} rate`));
const rifiuto = computed(() => fraseDaAprire(errori.value));
const altroErrore = computed(() => avviso.value ?? (rifiuto.value ? null : (Object.values(errori.value)[0] ?? null)));

let coda: typeof gruppi.value = [];
let emesseDiFila = 0;

function finisci() {
    inCorso.value = false;
    if (emesseDiFila > 0) emit('emesse');
}

function prossimo() {
    const g = coda.shift();
    if (!g) {
        finisci();
        if (noticeDelServer.value === null) emit('update:open', false);

        return;
    }
    router.post(g.emetti_href, {
        rate_ids: g.rate_ids,
        data_emissione: giorno.value,
        descrizione_personalizzata: '',
        invia_notifiche: visibili.value,
        acconti_da_scalare: acconti[g.piano_rate_id] ?? [],
    }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            // Un rifiuto del server arriva come redirect con un errore nel flash: non si dice emessa una rata che non lo è.
            const flash = page.props.flash?.message;
            if (flash?.type === 'error') {
                avviso.value = flash.message ?? 'La rata non è stata emessa.';
                coda = [];
                finisci();

                return;
            }
            // Un avviso è una richiesta andata a buon fine che non ha scritto niente: si dice, e la finestra resta aperta a dirlo.
            if (flash?.type === 'warning') noticeDelServer.value = flash.message ?? null;
            emesseDiFila++;
            prossimo();
        },
        onError: (e: Record<string, string>) => {
            errori.value = e;
            coda = [];
            finisci();
        },
    });
}

function emetti() {
    if (inCorso.value || gruppi.value.length === 0) return;
    errori.value = {};
    avviso.value = null;
    noticeDelServer.value = null;
    inCorso.value = true;
    emesseDiFila = 0;
    coda = [...gruppi.value];
    prossimo();
}
</script>

<template>
    <Dialog :open="open" @update:open="(v: boolean) => { if (!inCorso) emit('update:open', v); }">
        <DialogContent :class="CONTENUTO_LARGO" data-testid="finestra-emetti-rate">
            <DialogHeader :class="TESTA">
                <DialogTitle class="text-base">Emetti le rate mai emesse del {{ anno }}</DialogTitle>
                <DialogDescription class="text-xs">Scegli quali emettere. Le altre restano da scegliere nella carta.</DialogDescription>
            </DialogHeader>
            <div :class="CORPO">
                <div :class="GRUPPO">
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[420px] text-xs" data-testid="rate-da-emettere">
                            <thead><tr class="text-left text-muted-foreground">
                                <th class="w-7 py-1 pr-2 font-medium"><Checkbox :model-value="tutte ? true : alcune ? 'indeterminate' : false" aria-label="Tutte le rate" data-testid="tutte-le-rate" @update:model-value="(v: boolean | 'indeterminate') => alternaTutte(v === true)" /></th>
                                <th class="py-1 pr-2 font-medium">Il piano</th><th class="py-1 pr-2 font-medium">Rata</th><th class="py-1 pr-2 font-medium">Scadenza</th><th class="py-1 text-right font-medium">Importo</th>
                            </tr></thead>
                            <tbody>
                                <tr v-for="r in rate" :key="r.rata_id" class="border-t border-border tabular-nums" :data-rata="r.rata_id">
                                    <td class="py-1.5 pr-2"><Checkbox :model-value="scelte.includes(r.rata_id)" :aria-label="`Rata ${r.numero} di ${r.piano}`" :data-testid="`spunta-rata-${r.rata_id}`" @update:model-value="(v: boolean | 'indeterminate') => alterna(r.rata_id, v === true)" /></td>
                                    <td class="py-1.5 pr-2 break-words">{{ r.piano }}</td>
                                    <td class="py-1.5 pr-2">{{ r.numero }}</td>
                                    <td class="py-1.5 pr-2">{{ r.scadenza ? giornoItaliano(r.scadenza) : '—' }}</td>
                                    <td class="py-1.5 text-right">{{ euro(r.importo) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <!-- La domanda degli acconti, come nell'emissione di sempre: una per piano, con le rate scelte di quel piano. Senza acconti non disegna niente: nessun gruppo vuoto con il suo bordo. -->
                    <AccontiDaScalare v-for="g in gruppi" :key="g.piano_rate_id" :model-value="acconti[g.piano_rate_id] ?? []" :indirizzo="open ? g.acconti_href : null" :rate-ids="g.rate_ids"
                        @update:model-value="(v: number[]) => { acconti[g.piano_rate_id] = v; }" />
                </div>

                <div :class="GRUPPO">
                    <label class="grid max-w-[220px] gap-1 text-xs text-muted-foreground">Data di emissione
                        <CampoGiorno v-model="giorno" class="h-[30px] text-[13px]" aria-label="Data di emissione" data-testid="data-di-emissione" />
                    </label>
                    <label class="flex cursor-pointer items-start gap-2 text-[13px]" data-testid="rendi-visibili">
                        <Checkbox :model-value="visibili" class="mt-0.5" aria-label="Rendi visibili ai condòmini" @update:model-value="(v) => { visibili = v === true; }" />
                        <span class="grid gap-0.5">
                            <span class="font-medium">Rendi visibili ai condòmini</span>
                            <span class="text-xs text-muted-foreground">Spenta, le rate si registrano ma i condòmini non le vedono nel portale finché non le pubblichi dal piano rate.</span>
                        </span>
                    </label>
                    <RifiutoEsercizioDaAprire solo-rifiuto :errore="rifiuto" :condominio-id="condominioId" />
                    <p v-if="altroErrore" :class="ARANCIO" role="alert" data-testid="errore-dell-emissione">{{ altroErrore }}</p>
                    <p v-if="noticeDelServer" class="rounded-lg bg-muted/60 px-2.5 py-2 text-xs leading-snug text-foreground" role="status" data-testid="avviso-dell-emissione">{{ noticeDelServer }}</p>
                    <p class="rounded-lg bg-muted/60 px-2.5 py-2 text-xs leading-snug text-foreground">La rata si emette nel {{ nuovo }}, alla data che scegli, e tiene la sua scadenza del {{ anno }}. Gli acconti da scalare si chiedono come nell'emissione di sempre.</p>
                </div>
            </div>
            <div :class="PIEDE">
                <p class="min-w-[120px] flex-1" />
                <div :class="PULSANTI">
                    <button type="button" :class="PULSANTE_CHIARO" :disabled="inCorso" data-azione="annulla-emissione" @click="emit('update:open', false)">Annulla</button>
                    <button type="button" :class="PULSANTE_NERO" :disabled="inCorso || scelte.length === 0 || !giorno" data-azione="emetti" @click="emetti">
                        <LoaderCircle v-if="inCorso" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" /><Send v-else class="size-3.5 shrink-0" aria-hidden="true" />{{ pulsante }}
                    </button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
