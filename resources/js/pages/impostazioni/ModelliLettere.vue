<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Modelli delle lettere», da «Impostazioni → Stampe»: per ogni tipo prima il testo del programma (non si modifica, si duplica), poi i modelli
 * dello studio, con il nome, «vale per», chi l'ha cambiato e il giorno; il filtro per condominio (quelli del condominio e quelli per tutti). Il modulo
 * chiede il tipo (solo per un modello nuovo: un modello non cambia tipo), il nome, «vale per» (nessuno già scelto) e il testo, con i campi e l'anteprima
 * con i valori d'esempio del server. Il condominio, in «vale per» e nel filtro, si sceglie con la ricerca: i condomini possono essere cento. Eliminare chiede la conferma (le lettere già scritte non cambiano) e manda una richiesta sola. Chi non gestisce le impostazioni di stampa
 * vede i modelli e basta (ci arriva dalla finestra delle lettere): per lui niente ritorno verso le impostazioni, che gli risponderebbero di no. Dalla
 * 1.12.0-beta.9 anche l'email dei fogli del conguaglio ha i suoi modelli, con i suoi campi (`campi_per_tipo`: [nome], [condominio], [esercizio]).
 *
 * Nella grafica nuova (decisione 1049), come le altre impostazioni: in alto «‹ Stampe» e «Guida» nera, per ultima; tre card con il solo dato; una scheda per
 * tipo, sottolineata, al posto del menu «Tipo», con il numero dei modelli dello studio; nella scheda il filtro per condominio e «Nuovo modello», poi le righe
 * come le carte dello studio. La finestra del modello è quella dello standard delle finestre (ancorata in alto, i gruppi, il piede con il riepilogo), e un
 * clic su un campo lo mette nel testo dove c'è il cursore. Salvare ed eliminare tengono la scheda aperta (`preserveState`). I menu sono quelli dell'elenco
 * delle segnalazioni (`MenuFiltroSelect`); il tipo di un modello salvato non cambia, e nella finestra si legge e basta.
 */
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import AppLayout from '@/layouts/AppLayout.vue';
import Alert from '@/components/Alert.vue';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { BookOpen, Check, ChevronLeft, Copy, FileText, Pencil, Plus, Trash2, X } from 'lucide-vue-next';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import type { Flash } from '@/types/flash';
import {
    FRASE_ELIMINA, FRASE_PAGINA_SENZA_PERMESSO, FRASE_PROGRAMMA, nomeDellaCopia, riempiEsempio, testoCambiato, testoValePer,
    type Esempio, type ModelloDellaPagina, type TipoModello,
} from '@/lib/gestionale/lettere/modelli';
import { giorno } from '@/lib/gestionale/debiti/rateScadute';
import { fraseFissa } from '@/lib/gestionale/rendiconto/invioDeiFogli';
import ModelliDelVerbale, { type SezioneDelVerbale } from '@/components/assemblee/verbale/ModelliDelVerbale.vue';
import ModelliLettereGuide from '@/components/guides/ModelliLettereGuide.vue';
import { AVVISO, PULSANTE_CHIARO, PULSANTE_NERO, RIQUADRO, SPIEGAZIONE_RIGA } from '@/components/impostazioni/caselle/classi';
import { CONTENUTO_LARGO, CORPO, GRUPPO, PIEDE, PULSANTI, RIEPILOGO, TESTA, TITOLO_GRUPPO } from '@/components/assemblee/verbale/finestra';
import { FILA_PULSANTI, PULSANTE_ROSSO } from '@/lib/finestre/pulsanti';
import { vSfumaAiBordi } from '@/lib/sfumaAiBordi';

const props = defineProps<{
    tipi: Array<{ tipo: TipoModello; nome: string }>;
    testi_del_programma: Record<TipoModello, string>;
    modelli: ModelloDellaPagina[];
    condomini: Array<{ id: number; nome: string }>;
    campi: Record<string, string>;
    /** I tipi con campi diversi da quelli delle lettere (l'email dei fogli del conguaglio). */
    campi_per_tipo?: Record<string, Record<string, string>>;
    /** Quello che un tipo dice sempre fuori dal modello: la frase della proposta dell'email dei fogli. */
    frase_proposta_per_tipo?: Record<string, string>;
    esempio: Esempio;
    puo_modificare: boolean;
    /** La sezione «Il verbale dell'assemblea»: il testo del programma, i modelli dello studio con i due testi, i campi. */
    verbale?: SezioneDelVerbale;
}>();

const page = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => page.props?.flash?.message);
const mostraGuida = ref(false);

// ── Le card: il solo dato ────────────────────────────────────────────
type ModelloQualsiasi = { nome: string; condominio: { id: number; nome: string } | null; cambiato_il: string | null };
const tuttiIModelli = computed<ModelloQualsiasi[]>(() => [...props.modelli, ...(props.verbale?.modelli ?? [])]);
const perUnCondominio = computed(() => tuttiIModelli.value.filter((m) => m.condominio !== null));
const quantiCondomini = computed(() => new Set(perUnCondominio.value.map((m) => m.condominio!.id)).size);
/** L'ultimo modello cambiato: il giorno, e accanto il nome. Le date arrivano come `Y-m-d`, e si confrontano come testo. */
const ultimoCambiato = computed(() => tuttiIModelli.value.filter((m) => m.cambiato_il)
    .reduce<ModelloQualsiasi | null>((u, m) => (!u || (m.cambiato_il as string) > (u.cambiato_il as string) ? m : u), null));
const ETICHETTA_CARD = 'flex items-center gap-1.5 text-xs font-medium text-muted-foreground';
const ACCANTO = 'text-sm font-medium text-muted-foreground';
const colore = (n: number) => (n === 0 ? 'text-muted-foreground' : 'text-foreground');

// ── Le schede: una per tipo, e il verbale ────────────────────────────
type Scheda = TipoModello | 'verbale';
const schede = computed(() => [
    ...props.tipi.map((t) => ({ chiave: t.tipo as Scheda, nome: t.nome, quanti: props.modelli.filter((m) => m.tipo === t.tipo).length })),
    ...(props.verbale ? [{ chiave: 'verbale' as Scheda, nome: 'Il verbale dell\'assemblea', quanti: props.verbale.modelli.length }] : []),
]);
const scheda = ref<Scheda>(props.tipi[0]?.tipo ?? 'verbale');
const tipoDellaScheda = computed(() => props.tipi.find((t) => t.tipo === scheda.value) ?? null);
const linguetta = (attiva: boolean) => ['inline-flex h-[42px] shrink-0 items-center gap-1.5 border-b-2 px-2.5 text-[13px] whitespace-nowrap transition-colors sm:h-11 sm:gap-2 sm:px-3', attiva
    ? 'border-foreground font-semibold text-foreground' : 'border-transparent font-medium text-muted-foreground hover:text-foreground'];

// ── Il filtro per condominio ─────────────────────────────────────────
/** Vuoto: tutti i modelli; 'tutti': solo quelli per tutti i condomini; l'id di un condominio: quelli validi lì (suoi e per tutti). */
const filtroCondominio = ref<string | null>(null);
const scelteDelFiltro = computed<OpzioneFiltroSelect[]>(() => [{ value: 'tutti', label: 'Solo quelli per tutti i condomini' },
    ...props.condomini.map((c) => ({ value: String(c.id), label: `Validi per ${c.nome}` }))]);
const scelteValePer = computed<OpzioneFiltroSelect[]>(() => [{ value: 'tutti', label: 'Tutti i condomini' }, ...props.condomini.map((c) => ({ value: String(c.id), label: c.nome }))]);
const scelteDelTipo = computed<OpzioneFiltroSelect[]>(() => props.tipi.map((t) => ({ value: t.tipo, label: t.nome })));
const nomeDelTipo = (tipo: TipoModello | '') => props.tipi.find((t) => t.tipo === tipo)?.nome ?? '';
const passaIlFiltro = (m: ModelloDellaPagina) => (!filtroCondominio.value ? true
    : filtroCondominio.value === 'tutti' ? m.condominio === null
        : m.condominio === null || m.condominio.id === Number(filtroCondominio.value));
const modelliDi = (tipo: TipoModello) => props.modelli.filter((m) => m.tipo === tipo && passaIlFiltro(m));

// ── Il modulo ────────────────────────────────────────────────────────
/** `valePer`: null finché non si sceglie; 'tutti', o l'id di un condominio. */
interface Modulo { aperto: boolean; id: number | null; tipo: TipoModello | ''; nome: string; valePer: string | null; testo: string }
const chiuso = (): Modulo => ({ aperto: false, id: null, tipo: '', nome: '', valePer: null, testo: '' });
const modulo = ref<Modulo>(chiuso());
const errori = ref<Record<string, string>>({});
const inCorso = ref(false);
const verbaleRef = ref<{ nuovo: () => void } | null>(null);

function apri(m: Omit<Modulo, 'aperto'>) {
    errori.value = {};
    modulo.value = { aperto: true, ...m };
}
/** «Nuovo modello» della scheda: del tipo della scheda; nella scheda del verbale, la finestra del verbale. */
function nuovo() {
    if (scheda.value === 'verbale') {
        verbaleRef.value?.nuovo();

        return;
    }
    apri({ id: null, tipo: scheda.value, nome: '', valePer: null, testo: '' });
}
const modifica = (m: ModelloDellaPagina) => apri({ id: m.id, tipo: m.tipo, nome: m.nome, valePer: m.condominio ? String(m.condominio.id) : 'tutti', testo: m.testo });
/** «Duplica»: un modello nuovo con lo stesso testo; dal testo del programma «vale per» non è scelto. */
const duplicaDalProgramma = (tipo: TipoModello) => apri({ id: null, tipo, nome: nomeDellaCopia(null, tipo), valePer: null, testo: props.testi_del_programma[tipo] ?? '' });
const duplica = (m: ModelloDellaPagina) => apri({ id: null, tipo: m.tipo, nome: nomeDellaCopia(m.nome, m.tipo), valePer: m.condominio ? String(m.condominio.id) : 'tutti', testo: m.testo });

const salvabile = computed(() => modulo.value.tipo !== '' && modulo.value.nome.trim() !== '' && !!modulo.value.valePer && modulo.value.testo.trim() !== '');
/** I campi del tipo scelto nel modulo: quelli delle lettere, o quelli del tipo che ne ha altri. */
const campiDelModulo = computed(() => (modulo.value.tipo !== '' ? props.campi_per_tipo?.[modulo.value.tipo] : undefined) ?? props.campi);
const anteprima = computed(() => riempiEsempio(modulo.value.testo, props.esempio, campiDelModulo.value));
/** Quello che un tipo dice sempre fuori dal modello (l'email dei fogli: la frase della proposta e l'ora del calcolo); null per le lettere. */
const fraseFissaDi = (tipo: TipoModello | '') => (tipo !== '' && props.frase_proposta_per_tipo?.[tipo] ? fraseFissa(props.frase_proposta_per_tipo[tipo]) : null);

/** Un clic su un campo lo mette nel testo dove c'è il cursore (in fondo, se il testo non è mai stato toccato), e il cursore va dopo il campo. */
const campoDelTesto = ref<HTMLElement | null>(null);
const cursore = ref<{ inizio: number; fine: number } | null>(null);
function ricordaIlCursore(e: Event) {
    const t = e.target as HTMLTextAreaElement;
    cursore.value = { inizio: t.selectionStart, fine: t.selectionEnd };
}
async function inserisciCampo(campo: string) {
    const testo = modulo.value.testo;
    const { inizio, fine } = cursore.value ?? { inizio: testo.length, fine: testo.length };
    modulo.value.testo = testo.slice(0, inizio) + campo + testo.slice(fine);
    const dopo = inizio + campo.length;
    cursore.value = { inizio: dopo, fine: dopo };
    await nextTick();
    const area = campoDelTesto.value?.querySelector('textarea');
    if (area) {
        area.focus();
        area.setSelectionRange(dopo, dopo);
    }
}

/** Salvare ed eliminare tengono aperta la scheda e il filtro: la pagina torna con i modelli nuovi, senza rimontarsi. */
const VISITA = { preserveScroll: true, preserveState: true } as const;

function salva() {
    if (!salvabile.value || inCorso.value) {
        return;
    }
    const m = modulo.value;
    const corpo = { nome: m.nome, testo: m.testo, condominio_id: m.valePer === 'tutti' ? null : Number(m.valePer) };
    const opzioni = {
        ...VISITA,
        onStart: () => { inCorso.value = true; },
        onFinish: () => { inCorso.value = false; },
        onSuccess: () => { modulo.value = chiuso(); cursore.value = null; },
        onError: (e: Record<string, string>) => { errori.value = e; },
    };
    if (m.id === null) {
        router.post(route('impostazioni.stampe.modelli-lettere.store'), { tipo: m.tipo, ...corpo }, opzioni);
    } else {
        router.put(route('impostazioni.stampe.modelli-lettere.update', { modello: m.id }), corpo, opzioni);
    }
}

// ── Eliminare ────────────────────────────────────────────────────────
const daEliminare = ref<ModelloDellaPagina | null>(null);
/** Una richiesta sola: un doppio clic ne manderebbe una seconda, che troverebbe il modello già eliminato. */
const eliminando = ref(false);
function elimina() {
    const m = daEliminare.value;
    if (!m || eliminando.value) {
        return;
    }
    eliminando.value = true;
    router.delete(route('impostazioni.stampe.modelli-lettere.destroy', { modello: m.id }), {
        ...VISITA,
        onFinish: () => { eliminando.value = false; daEliminare.value = null; },
    });
}

const BADGE = 'inline-flex items-center rounded-md border border-border bg-muted/60 px-1.5 py-px text-xs font-medium whitespace-nowrap text-muted-foreground';
const TESTO_DEL_MODELLO = 'whitespace-pre-line rounded-lg bg-muted/40 px-3 py-2 text-[13px] leading-relaxed text-foreground';
</script>

<template>
    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <Head title="Modelli delle lettere" />

        <div class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-8 sm:px-6 md:pt-6">
            <h1 class="sr-only">Modelli delle lettere</h1>

            <!-- In alto: «‹ Stampe» a sinistra, solo a chi gestisce le impostazioni di stampa; «Guida» nera a destra. -->
            <div class="sm:min-h-[38px] flex flex-wrap items-center justify-between gap-2">
                <Link v-if="puo_modificare" href="/impostazioni/stampe" data-azione="stampe" :class="PULSANTE_CHIARO">
                    <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>Stampe</span>
                </Link>
                <span v-else />
                <button type="button" data-azione="guida" :class="PULSANTE_NERO" @click="mostraGuida = true">
                    <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>Guida</span>
                </button>
            </div>

            <div v-if="flashMessage"><Alert :message="flashMessage.message" :type="flashMessage.type" /></div>

            <p v-if="!puo_modificare" :class="AVVISO" data-testid="senza-permesso">{{ FRASE_PAGINA_SENZA_PERMESSO }}</p>

            <!-- Le card: il solo dato. -->
            <div class="grid grid-cols-1 gap-3 md:grid-cols-3" data-testid="card-dei-modelli">
                <div :class="[RIQUADRO, 'min-w-0 px-4 py-3.5']" data-card="dello-studio">
                    <p :class="ETICHETTA_CARD"><FileText class="size-3.5 shrink-0" aria-hidden="true" /> Modelli dello studio</p>
                    <p class="mt-1 text-lg font-semibold tabular-nums" :class="colore(tuttiIModelli.length)" data-valore>{{ tuttiIModelli.length }}</p>
                </div>
                <div :class="[RIQUADRO, 'min-w-0 px-4 py-3.5']" data-card="per-un-condominio">
                    <p :class="ETICHETTA_CARD"><FileText class="size-3.5 shrink-0" aria-hidden="true" /> Per un condominio</p>
                    <p class="mt-1 text-lg font-semibold tabular-nums" :class="colore(perUnCondominio.length)" data-valore>
                        {{ perUnCondominio.length }}
                        <span v-if="quantiCondomini > 0" :class="ACCANTO" data-accanto>{{ quantiCondomini === 1 ? 'in 1 condominio' : `in ${quantiCondomini} condomini` }}</span>
                    </p>
                </div>
                <div :class="[RIQUADRO, 'min-w-0 px-4 py-3.5']" data-card="ultimo-cambiato">
                    <p :class="ETICHETTA_CARD"><Pencil class="size-3.5 shrink-0" aria-hidden="true" /> L'ultimo cambiato</p>
                    <p class="mt-1 text-lg font-semibold break-words" :class="ultimoCambiato ? 'text-foreground' : 'text-muted-foreground'" data-valore>
                        <template v-if="ultimoCambiato">{{ giorno(ultimoCambiato.cambiato_il as string) }} <span :class="ACCANTO" data-accanto>{{ ultimoCambiato.nome }}</span></template>
                        <template v-else>Nessuno</template>
                    </p>
                </div>
            </div>

            <section :class="RIQUADRO" data-testid="riquadro-dei-modelli">
                <!-- Le schede, sottolineate: una per tipo, e il verbale. Il numero è quello dei modelli dello studio. -->
                <div class="border-b border-border px-2 md:px-3">
                    <div v-sfuma-ai-bordi class="flex flex-nowrap items-stretch gap-1 overflow-x-auto" role="tablist" aria-label="I tipi di modello">
                        <button v-for="s in schede" :id="`scheda-${s.chiave}`" :key="s.chiave" type="button" role="tab" :aria-selected="scheda === s.chiave"
                            :class="linguetta(scheda === s.chiave)" :data-testid="`scheda-${s.chiave}`" @click="scheda = s.chiave">
                            {{ s.nome }}
                            <span class="inline-flex h-5 items-center rounded-md bg-muted px-1.5 text-xs font-medium tabular-nums text-muted-foreground" data-quanti>{{ s.quanti }}</span>
                        </button>
                    </div>
                </div>

                <!-- Nella scheda: il filtro per condominio e «Nuovo modello». -->
                <div class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center sm:justify-between md:px-5">
                    <div class="w-full sm:w-[265px]" data-testid="filtro-condominio">
                        <MenuFiltroSelect v-model="filtroCondominio" id="filtro-condominio" :options="scelteDelFiltro" placeholder="Tutti i modelli"
                            placeholder-ricerca="Cerca un condominio…" testo-vuoto="Nessun condominio trovato" searchable clearable aria-label="Filtra per condominio" />
                    </div>
                    <button v-if="puo_modificare" type="button" :class="PULSANTE_CHIARO" data-testid="nuovo-modello" @click="nuovo">
                        <Plus class="size-3.5 shrink-0" aria-hidden="true" /> Nuovo modello
                    </button>
                </div>

                <ul v-if="tipoDellaScheda" class="divide-y divide-border border-t border-border" :data-testid="`tipo-${tipoDellaScheda.tipo}`">
                    <!-- Il testo del programma: non si modifica, si duplica. -->
                    <li class="space-y-2 bg-muted/30 px-4 py-3.5 md:px-5" :data-testid="`programma-${tipoDellaScheda.tipo}`">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm font-semibold text-foreground">Testo del programma</span>
                            <span :class="BADGE">Non si modifica</span>
                            <button v-if="puo_modificare" type="button" :class="[PULSANTE_CHIARO, 'ml-auto']" @click="duplicaDalProgramma(tipoDellaScheda.tipo)">
                                <Copy class="size-3.5 shrink-0" aria-hidden="true" /> Duplica
                            </button>
                        </div>
                        <p :class="SPIEGAZIONE_RIGA">{{ FRASE_PROGRAMMA }}</p>
                        <p :class="TESTO_DEL_MODELLO">{{ testi_del_programma[tipoDellaScheda.tipo] }}</p>
                        <p v-if="fraseFissaDi(tipoDellaScheda.tipo)" :class="SPIEGAZIONE_RIGA" :data-testid="`frase-fissa-${tipoDellaScheda.tipo}`">{{ fraseFissaDi(tipoDellaScheda.tipo) }}</p>
                    </li>

                    <!-- I modelli dello studio. -->
                    <li v-for="m in modelliDi(tipoDellaScheda.tipo)" :key="m.id" class="space-y-2 px-4 py-3.5 md:px-5" :data-testid="`modello-${m.id}`">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-start">
                            <div class="min-w-0 flex-1 space-y-0.5">
                                <p class="text-sm font-semibold text-foreground">{{ m.nome }}</p>
                                <p class="flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground">
                                    <span>{{ testoValePer(m.condominio) }}</span>
                                    <template v-if="testoCambiato(m)"><span aria-hidden="true">·</span><span>{{ testoCambiato(m) }}</span></template>
                                </p>
                            </div>
                            <div v-if="puo_modificare" class="flex flex-wrap items-center gap-1.5">
                                <button type="button" :class="PULSANTE_CHIARO" @click="modifica(m)"><Pencil class="size-3.5 shrink-0" aria-hidden="true" /> Modifica</button>
                                <button type="button" :class="PULSANTE_CHIARO" @click="duplica(m)"><Copy class="size-3.5 shrink-0" aria-hidden="true" /> Duplica</button>
                                <button type="button" :class="[PULSANTE_CHIARO, 'text-red-600 dark:text-red-400']" @click="daEliminare = m"><Trash2 class="size-3.5 shrink-0" aria-hidden="true" /> Elimina</button>
                            </div>
                        </div>
                        <p :class="TESTO_DEL_MODELLO">{{ m.testo }}</p>
                    </li>

                    <li v-if="modelliDi(tipoDellaScheda.tipo).length === 0" class="px-4 py-6 text-center text-[13px] text-muted-foreground md:px-5" data-testid="nessun-modello">
                        {{ filtroCondominio ? 'Nessun modello dello studio con questo filtro.' : 'Ancora nessun modello dello studio: «Duplica» il testo del programma, o «Nuovo modello».' }}
                    </li>
                </ul>

                <!-- Il verbale dell'assemblea: il testo del programma e i modelli dello studio, con lo stesso editor del verbale. -->
                <ModelliDelVerbale v-if="verbale && scheda === 'verbale'" ref="verbaleRef" :verbale="verbale" :condomini="condomini" :puo-modificare="puo_modificare"
                    :filtro-condominio="filtroCondominio" />
            </section>
        </div>

        <!-- La finestra del modello: lo standard delle finestre, ancorata in alto, i gruppi, il riepilogo nel piede. -->
        <Dialog :open="modulo.aperto" @update:open="(v: boolean) => { if (!v) modulo = chiuso(); }">
            <DialogContent :class="CONTENUTO_LARGO" data-testid="finestra-modello" @open-auto-focus.prevent>
                <DialogHeader :class="TESTA">
                    <DialogTitle>{{ modulo.id === null ? 'Nuovo modello' : 'Modifica il modello' }}</DialogTitle>
                    <DialogDescription>Il testo si riempie per ogni persona con i campi; nella finestra della lettera resta modificabile.</DialogDescription>
                </DialogHeader>
                <div :class="CORPO">
                    <section :class="GRUPPO">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="space-y-1">
                                <label for="form-tipo" :class="TITOLO_GRUPPO">Tipo</label>
                                <!-- Un modello salvato non cambia tipo: il tipo si legge e basta; per un altro tipo si duplica. -->
                                <p v-if="modulo.id !== null" id="form-tipo" class="flex h-9 items-center rounded-lg border border-border bg-muted/40 px-2.5 text-[13px] font-medium text-foreground"
                                    data-testid="form-tipo-fisso">{{ nomeDelTipo(modulo.tipo) }}</p>
                                <div v-else data-testid="form-tipo">
                                    <MenuFiltroSelect id="form-tipo" :model-value="modulo.tipo || null" :options="scelteDelTipo" placeholder="Scegli il tipo" :searchable="false" :clearable="false"
                                        altezza-media :errore="Boolean(errori.tipo)" aria-label="Tipo" @update:model-value="(v) => { modulo.tipo = (v ?? '') as TipoModello | ''; }" />
                                </div>
                                <span v-if="errori.tipo" class="block text-xs text-red-600 dark:text-red-400">{{ errori.tipo }}</span>
                            </div>
                            <div class="space-y-1" data-testid="form-vale-per">
                                <label for="form-vale-per" :class="TITOLO_GRUPPO">Vale per</label>
                                <MenuFiltroSelect id="form-vale-per" v-model="modulo.valePer" :options="scelteValePer" placeholder="Scegli per quali condomini"
                                    placeholder-ricerca="Cerca un condominio…" testo-vuoto="Nessun condominio trovato" searchable :clearable="false" altezza-media
                                    :errore="Boolean(errori.condominio_id)" aria-label="Vale per" />
                                <span v-if="errori.condominio_id" class="block text-xs text-red-600 dark:text-red-400">{{ errori.condominio_id }}</span>
                            </div>
                        </div>
                        <div class="space-y-1">
                            <label for="form-nome" :class="TITOLO_GRUPPO">Nome del modello</label>
                            <Input id="form-nome" v-model="modulo.nome" maxlength="120" class="h-9 rounded-lg border-border text-sm shadow-none" data-testid="form-nome" />
                            <span v-if="errori.nome" class="block text-xs text-red-600 dark:text-red-400">{{ errori.nome }}</span>
                        </div>
                    </section>
                    <section :class="GRUPPO">
                        <label for="form-testo" :class="TITOLO_GRUPPO">Testo</label>
                        <div ref="campoDelTesto">
                            <Textarea id="form-testo" v-model="modulo.testo" rows="8" class="rounded-lg border-border text-sm shadow-none" data-testid="form-testo"
                                @select="ricordaIlCursore" @keyup="ricordaIlCursore" @click="ricordaIlCursore" @input="ricordaIlCursore" />
                        </div>
                        <span v-if="errori.testo" class="block text-xs text-red-600 dark:text-red-400">{{ errori.testo }}</span>
                        <p v-if="fraseFissaDi(modulo.tipo)" class="text-xs text-muted-foreground" data-testid="form-frase-fissa">{{ fraseFissaDi(modulo.tipo) }}</p>
                    </section>
                    <section :class="GRUPPO">
                        <p :class="TITOLO_GRUPPO">I campi, che si riempiono per ogni persona: un clic li mette nel testo</p>
                        <ul class="space-y-1" data-testid="form-campi">
                            <li v-for="(descrizione, campo) in campiDelModulo" :key="campo" class="flex items-start gap-2 text-xs text-foreground">
                                <button type="button" class="inline-flex h-6 shrink-0 cursor-pointer items-center rounded-md border border-border bg-card px-1.5 text-xs font-semibold hover:bg-muted/70"
                                    :data-campo="campo" @click="inserisciCampo(String(campo))">{{ campo }}</button>
                                <span class="pt-1 text-muted-foreground">{{ descrizione }}</span>
                            </li>
                        </ul>
                    </section>
                    <section v-if="modulo.testo.trim()" :class="GRUPPO">
                        <p :class="TITOLO_GRUPPO">Anteprima, con valori d'esempio</p>
                        <p :class="TESTO_DEL_MODELLO" data-testid="form-anteprima">{{ anteprima }}</p>
                    </section>
                </div>
                <div :class="PIEDE">
                    <p :class="RIEPILOGO" role="status">Cambiare un modello non cambia le lettere già scritte.</p>
                    <div :class="PULSANTI">
                        <button type="button" :class="[PULSANTE_NERO, 'px-3']" :disabled="!salvabile || inCorso" data-testid="form-salva" @click="salva"><Check class="size-3.5 shrink-0" aria-hidden="true" /> Salva il modello</button>
                        <button type="button" :class="[PULSANTE_CHIARO, 'px-3']" data-testid="form-annulla" @click="modulo = chiuso()"><X class="size-3.5 shrink-0" aria-hidden="true" /> Annulla</button>
                    </div>
                </div>
            </DialogContent>
        </Dialog>

        <!-- «Elimina»: la conferma in una finestra, con il nome del modello, come «Elimina» delle carte. -->
        <Dialog :open="daEliminare !== null" @update:open="(v: boolean) => { if (!v) daEliminare = null; }">
            <DialogContent class="sm:max-w-md" data-testid="conferma-elimina">
                <DialogHeader class="text-left">
                    <DialogTitle>Eliminare «{{ daEliminare?.nome }}»?</DialogTitle>
                    <DialogDescription>{{ FRASE_ELIMINA }}</DialogDescription>
                </DialogHeader>
                <div :class="FILA_PULSANTI">
                    <button type="button" :class="PULSANTE_ROSSO" data-testid="elimina-conferma" :disabled="eliminando" @click="elimina">
                        <Trash2 class="size-3.5 shrink-0" aria-hidden="true" /> Elimina il modello
                    </button>
                    <button type="button" :class="[PULSANTE_CHIARO, 'px-3']" @click="daEliminare = null"><X class="size-3.5 shrink-0" aria-hidden="true" /> Annulla</button>
                </div>
            </DialogContent>
        </Dialog>

        <ModelliLettereGuide v-model:open="mostraGuida" />
    </AppLayout>
</template>
