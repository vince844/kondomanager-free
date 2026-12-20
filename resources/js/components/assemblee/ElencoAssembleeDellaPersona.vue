<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * L'elenco della linguetta «Assemblee» nella scheda della persona (decisioni 622 (5) e 651): una riga per assemblea, con l'assemblea, il condominio, «Per lei»
 * (un badge) e il chevron; la prima riga della pagina aperta, le altre si aprono con un tocco. Dentro: la convocazione, in sala, i voti con le dichiarazioni,
 * «Può impugnare», le delibere sulle sue cose e il collegamento all'assemblea. Al telefono ogni riga è una scheda. **Solo lo studio**: non va nel portale dei
 * condòmini. I testi delle persone (le dichiarazioni) sono testo, mai HTML.
 *
 * I voti si leggono per votazione (Coda 750 B2): il rendiconto e il riparto votati a parte con due voti diversi sono due righe («Punto 1, il rendiconto ·
 * Contrario»), e il riparto a favore va con i favorevoli («Favorevole ai punti 2, 3 e 5 e al riparto del punto 1»).
 */
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ChevronDown, ChevronUp, Gavel, Search } from 'lucide-vue-next';
import { usePermission } from '@/composables/permissions';
import { aiPunti, type PersonaInAssemblea } from '@/lib/assemblee/persona';

const props = withDefaults(
    defineProps<{
        assemblee: PersonaInAssemblea[];
        filtrata?: boolean;
    }>(),
    {
        filtrata: false,
    },
);
const { generateRoute } = usePermission();
/** Le righe girate a mano: la prima della pagina parte aperta (chiave negativa), le altre chiuse. */
const girate = ref<Set<number>>(new Set());
const elenco = computed(() => props.assemblee);

const aperta = (a: PersonaInAssemblea, i: number) => (i === 0 ? !girate.value.has(-a.id) : girate.value.has(a.id));
function giraLaRiga(a: PersonaInAssemblea, i: number) {
    const chiave = i === 0 ? -a.id : a.id;
    const nuovo = new Set(girate.value);
    if (nuovo.has(chiave)) nuovo.delete(chiave);
    else nuovo.add(chiave);
    girate.value = nuovo;
}
const indirizzo = (a: PersonaInAssemblea) => route(generateRoute('gestionale.assemblee.show'), { condominio: a.condominio_id, assemblea: a.id });

/** I punti favorevoli («ai punti 1, 2, 3 e 5», «ai punti 2 e 3 e al riparto del punto 1»), senza la parola «Favorevole» (nel badge). */
function puntiFavorevoli(a: PersonaInAssemblea): string | null {
    const punti = aiPunti(a.favorevole_ai_punti, a.favorevole_alle_parti ?? []);
    return punti === '' ? null : punti;
}

/** «Punto 1», o «Punto 1, il rendiconto» per una delle due votazioni del punto. */
const nomeDelVoto = (v: PersonaInAssemblea['altri_voti'][number]) => `Punto ${v.punto}${v.oggetto ? `, il ${v.oggetto}` : ''}`;

/** Colori del badge rounded-md per il voto: Favorevole verde, Contrario rosso, Astenuto e Assente grigi. */
function classeVoto(voto: string): string {
    const v = voto.trim().toLowerCase();
    if (v === 'favorevole') {
        return 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-300';
    }
    if (v === 'contrario') {
        return 'border-red-200 bg-red-50 text-red-700 dark:border-red-800/60 dark:bg-red-950/40 dark:text-red-300';
    }
    return 'border-border bg-muted text-muted-foreground';
}

const TONI: Record<string, string> = {
    ambra: 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300',
    verde: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300',
    grigio: 'bg-slate-100 text-slate-700 dark:bg-slate-700/50 dark:text-slate-300',
};
</script>

<template>
    <div data-testid="elenco-assemblee">
        <div v-if="elenco.length === 0" data-testid="nessuna-assemblea" class="px-6 py-11 text-center">
            <div class="mx-auto mb-3 flex size-11 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                <Search v-if="filtrata" class="size-5" aria-hidden="true" />
                <Gavel v-else class="size-5" aria-hidden="true" />
            </div>
            <p class="text-sm font-semibold text-foreground">
                {{ filtrata ? 'Nessuna assemblea per questi filtri.' : 'Nessuna assemblea per questa persona.' }}
            </p>
            <p class="mx-auto mt-1 max-w-md text-[13px] text-muted-foreground">
                {{
                    filtrata
                        ? 'Togli un filtro per vederle tutte.'
                        : 'Qui compaiono le assemblee in cui è convocata, di tutti i suoi condomìni.'
                }}
            </p>
        </div>
        <template v-else>
            <div class="hidden grid-cols-[minmax(0,1fr)_minmax(0,12rem)_9rem_2rem] gap-3 border-b border-border px-4 py-2 text-xs font-medium text-muted-foreground sm:grid">
                <span>Assemblea</span><span>Condominio</span><span>Per lei</span><span class="sr-only">Apri o chiudi</span>
            </div>
            <div class="divide-y divide-border/70">
                <div v-for="(a, i) in elenco" :key="a.id" data-testid="assemblea-della-persona">
                    <button
                        type="button"
                        class="grid w-full cursor-pointer grid-cols-[minmax(0,1fr)_2rem] items-center gap-x-3 gap-y-1 px-4 py-3 text-left transition-colors hover:bg-muted/35 sm:grid-cols-[minmax(0,1fr)_minmax(0,12rem)_9rem_2rem]"
                        :aria-expanded="aperta(a, i)"
                        data-testid="riga-assemblea"
                        @click="giraLaRiga(a, i)"
                    >
                        <span class="col-start-1 break-words text-sm font-medium text-foreground tabular-nums">{{ a.nome }}<template v-if="a.verbale"> · verbale n.&#160;{{ a.verbale }}</template></span>
                        <span class="col-start-1 break-words text-xs text-muted-foreground sm:col-start-2" data-testid="condominio-della-riga">{{ a.condominio }}</span>
                        <span class="col-start-1 sm:col-start-3">
                            <span v-if="a.per_lei" class="inline-block rounded-md px-2 py-0.5 text-xs font-medium" :class="TONI[a.per_lei.tono]" data-testid="per-lei">{{ a.per_lei.parola }}</span>
                        </span>
                        <component :is="aperta(a, i) ? ChevronUp : ChevronDown" class="col-start-2 row-start-1 h-4 w-4 shrink-0 justify-self-end text-muted-foreground sm:col-start-4" />
                    </button>

                    <dl
                        v-if="aperta(a, i)"
                        class="grid grid-cols-1 items-start gap-x-4 gap-y-0.5 border-t border-border/70 bg-muted/25 px-4 py-3.5 text-sm sm:grid-cols-[9.5rem_minmax(0,1fr)] sm:gap-y-2.5"
                        data-testid="assemblea-aperta"
                    >
                        <template v-if="a.convocazione"><dt class="pt-0 text-xs font-medium leading-5 text-muted-foreground sm:pt-0.5">Convocazione</dt><dd class="min-w-0 leading-5 text-foreground tabular-nums">{{ a.convocazione }}</dd></template>
                        <template v-if="a.in_sala"><dt class="pt-2 text-xs font-medium leading-5 text-muted-foreground first:pt-0 sm:pt-0.5">In sala</dt><dd class="min-w-0 leading-5 text-foreground">{{ a.in_sala }}</dd></template>
                        <template v-if="puntiFavorevoli(a) || a.altri_voti.length">
                            <dt class="pt-2 text-xs font-medium leading-5 text-muted-foreground first:pt-0 sm:pt-0.5">Voti</dt><dd class="min-w-0 space-y-2 text-foreground">
                                <div v-if="puntiFavorevoli(a)" class="space-y-0.5">
                                    <p data-testid="favorevoli" class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-sm leading-snug">
                                        <span data-badge-voto="Favorevole" class="inline-flex items-center rounded-md border px-2 py-0.5 text-xs font-semibold" :class="classeVoto('Favorevole')">Favorevole</span>{{ ' ' }}<strong class="font-semibold text-foreground">{{ puntiFavorevoli(a) }}</strong>
                                    </p>
                                    <p v-if="a.per_delega_da" data-voti-delega class="text-xs text-muted-foreground">Espressi da {{ a.per_delega_da }} per delega</p>
                                </div>
                                <div v-for="v in a.altri_voti" :key="`${v.punto}:${v.oggetto ?? ''}`" data-testid="voto-della-persona" class="space-y-0.5">
                                    <p class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-sm leading-snug">
                                        <strong class="font-semibold text-foreground">{{ nomeDelVoto(v) }}</strong>
                                        <span class="text-muted-foreground/65 select-none" aria-hidden="true">{{ ' · ' }}</span>
                                        <span :data-badge-voto="v.voto" class="inline-flex items-center rounded-md border px-2 py-0.5 text-xs font-semibold" :class="classeVoto(v.voto)">{{ v.voto }}</span>
                                        <template v-if="v.testo">
                                            <span data-sep-oggetto class="hidden text-muted-foreground/65 select-none sm:inline" aria-hidden="true">{{ ' · ' }}</span>
                                            <span data-oggetto-voto class="basis-full break-words text-foreground sm:basis-auto">{{ v.testo }}</span>
                                        </template>
                                    </p>
                                    <p v-for="(d, k) in v.dichiarazioni" :key="k" data-dichiarazione-voto class="break-words text-xs text-muted-foreground">Dichiarazione a verbale: «{{ d }}»</p>
                                </div>
                            </dd>
                        </template>
                        <template v-if="a.puo_impugnare_fino_al || a.impugnare_dopo_la_consegna">
                            <dt class="pt-2 text-xs font-medium leading-5 text-muted-foreground first:pt-0 sm:pt-0.5">Può impugnare</dt><dd data-puo-impugnare class="min-w-0 leading-5 text-foreground">
                                <template v-if="a.puo_impugnare_fino_al"><strong class="font-semibold text-foreground tabular-nums">Fino al {{ a.puo_impugnare_fino_al }}</strong> <span data-spiegazione-impugnare class="text-xs text-muted-foreground">(trenta giorni dal verbale)</span></template>
                                <template v-else><span data-spiegazione-impugnare class="text-muted-foreground">Trenta giorni da quando riceve il verbale</span></template>
                            </dd>
                        </template>
                        <dt class="pt-2 text-xs font-medium leading-5 text-muted-foreground first:pt-0 sm:pt-0.5">Sulle sue cose</dt><dd class="min-w-0 leading-5 text-foreground">
                            <template v-if="a.sulle_sue_cose.length"><p v-for="(c, k) in a.sulle_sue_cose" :key="k">{{ c.frase }}</p></template>
                            <span v-else class="text-muted-foreground">Nessuna delibera in questa assemblea.</span>
                        </dd>
                        <dt class="pt-2 text-xs font-medium leading-5 text-muted-foreground first:pt-0 sm:pt-0.5">Assemblea</dt><dd class="min-w-0 leading-5"><Link :href="indirizzo(a)" class="text-xs font-semibold text-sky-700 underline underline-offset-2 hover:text-sky-800 dark:text-sky-300 dark:hover:text-sky-200">Apri l'assemblea</Link></dd>
                    </dl>
                </div>
            </div>
        </template>
    </div>
</template>
