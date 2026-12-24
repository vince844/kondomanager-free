<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Info } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import Alert from '@/components/Alert.vue';
import GuidaAnagraficheStudio from '@/components/anagrafiche/GuidaAnagraficheStudio.vue';
import TestaSchedaAnagrafica from '@/components/anagrafiche/TestaSchedaAnagrafica.vue';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { usePermission } from '@/composables/permissions';
import AnagraficaLayout from '@/layouts/anagrafiche/AnagraficaLayout.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { formattaQuota } from '@/lib/anagrafiche/unitaDellaPersona';
import { parolaDelMezzo } from '@/lib/assemblee/persona';
import { giornoItaliano } from '@/lib/giorno';
import type { BreadcrumbItem } from '@/types';
import type { Flash } from '@/types/flash';

interface UnitaCollegata {
    id: number;
    etichetta: string;
    condominio: string | null;
    tipologia: string | null;
    quota: number | string | null;
    attivo: boolean;
    data_inizio: string | null;
    data_fine: string | null;
}

const props = defineProps<{
    anagrafica: {
        id: number;
        nome: string;
        indirizzo: string | null;
        email: string | null;
        email_secondaria: string | null;
        pec: string | null;
        telefono: string | null;
        cellulare: string | null;
        codice_fiscale: string | null;
        condomini?: Array<{ id: number; nome: string }>;
        [chiave: string]: unknown;
    };
    immobili: UnitaCollegata[];
    documenti_count: number;
    /** La riga delle assemblee (decisione 651; l'elenco è nella linguetta «Assemblee»): null senza «Vede le assemblee». */
    assemblee_riepilogo?: { totale: number; condomini: number; ultima: string | null } | null;
}>();

const { generatePath, generateRoute } = usePermission();

const page = usePage<{ flash: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);

const breadcrumbs: BreadcrumbItem[] = [];
const guidaAperta = ref(false);

const condomini = computed(() => props.anagrafica.condomini ?? []);

/** Nessun recapito è un caso normale in rubrica, e va detto invece di lasciare un riquadro vuoto. */
const senzaRecapiti = computed(
    () =>
        !props.anagrafica.indirizzo &&
        !props.anagrafica.telefono &&
        !props.anagrafica.cellulare &&
        !props.anagrafica.email &&
        !props.anagrafica.email_secondaria &&
        !props.anagrafica.pec,
);

const documento = computed(() => ({
    tipologia: (props.anagrafica.tipologia_documento as string | null) ?? null,
    numero: (props.anagrafica.numero_documento as string | null) ?? null,
    scadenza: (props.anagrafica.scadenza_documento as string | null) ?? null,
}));

const etichettaDocumento = computed(() => {
    if (documento.value.tipologia === 'id_card') return "Carta d'identità";
    if (documento.value.tipologia === 'passport') return 'Passaporto';
    return documento.value.tipologia || '—';
});

const scadenzaDocumento = computed(() => {
    const s = documento.value.scadenza;
    if (!s) return '—';
    return /^\d{4}-\d{2}-\d{2}/.test(s) ? giornoItaliano(s) : s;
});

const senzaDocumento = computed(
    () => !documento.value.tipologia && !documento.value.numero && !documento.value.scadenza,
);

/** Come si convoca la persona (art. 66 disp. att.): il mezzo scelto, o niente se lo propone il programma dai dati; e il giorno della PEC comunicata. */
const mezzoDellaPersona = computed(() => parolaDelMezzo(props.anagrafica.mezzo_convocazione as string | null));
const pecComunicataIl = computed(() => (props.anagrafica.pec_comunicata_il as string | null) ?? null);

/** L'account della persona, se c'è: attivo o sospeso (chi è sospeso non entra). */
const utente = computed(() => (props.anagrafica.user as { id: number; email: string; sospeso?: boolean } | null) ?? null);

/** Il ruolo sull'unità si legge come sta scritto sulla pivot, con la prima lettera maiuscola. */
function etichettaRuolo(tipologia: string | null): string {
    if (!tipologia) return '—';
    return tipologia.charAt(0).toUpperCase() + tipologia.slice(1).replace(/_/g, ' ');
}

function formattaDataUnita(data: string | null): string | null {
    if (!data) return null;
    return /^\d{4}-\d{2}-\d{2}/.test(data) ? giornoItaliano(data) : data;
}

</script>

<template>
    <Head :title="`${anagrafica.nome} — anagrafica`" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <div class="mx-auto w-full max-w-7xl space-y-4 px-4 pt-4 pb-16 sm:px-6 md:space-y-5 md:py-6">
                <TestaSchedaAnagrafica
                    :anagrafica="anagrafica"
                    :storia="{ tipo: 'anagrafica', id: anagrafica.id }"
                    @apri-guida="guidaAperta = true"
                >
                    <template v-if="flashMessage" #avviso>
                        <div>
                            <Alert :message="flashMessage.message" :type="flashMessage.type" />
                        </div>
                    </template>
                </TestaSchedaAnagrafica>

                <!-- RIGA 3: Linguette (AnagraficaLayout) e contenuto Dettagli -->
                <AnagraficaLayout>
                    <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,340px)] lg:gap-5">
                        <!-- COLONNA SINISTRA -->
                        <div class="min-w-0 space-y-4">
                            <!-- Card 1: Recapiti e contatti -->
                            <section data-card-recapiti class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                                <div class="border-b border-border/70 px-4 py-3 sm:px-5">
                                    <h2 class="text-sm font-semibold text-foreground">Recapiti e contatti</h2>
                                </div>

                                <div v-if="!senzaRecapiti" class="divide-y divide-border/70">
                                    <div v-if="anagrafica.indirizzo" class="grid grid-cols-1 gap-0.5 px-4 py-3 sm:grid-cols-[185px_minmax(0,1fr)] sm:gap-3 sm:px-5">
                                        <span class="text-xs font-medium text-muted-foreground sm:pt-0.5">Indirizzo</span>
                                        <span class="min-w-0 text-sm font-medium text-foreground break-words">{{ anagrafica.indirizzo }}</span>
                                    </div>
                                    <div v-if="anagrafica.telefono" class="grid grid-cols-1 gap-0.5 px-4 py-3 sm:grid-cols-[185px_minmax(0,1fr)] sm:gap-3 sm:px-5">
                                        <span class="text-xs font-medium text-muted-foreground sm:pt-0.5">Telefono fisso</span>
                                        <span class="min-w-0 text-sm font-medium text-foreground tabular-nums">{{ anagrafica.telefono }}</span>
                                    </div>
                                    <div v-if="anagrafica.cellulare" class="grid grid-cols-1 gap-0.5 px-4 py-3 sm:grid-cols-[185px_minmax(0,1fr)] sm:gap-3 sm:px-5">
                                        <span class="text-xs font-medium text-muted-foreground sm:pt-0.5">Cellulare</span>
                                        <span class="min-w-0 text-sm font-medium text-foreground tabular-nums">{{ anagrafica.cellulare }}</span>
                                    </div>
                                    <div v-if="anagrafica.email" class="grid grid-cols-1 gap-0.5 px-4 py-3 sm:grid-cols-[185px_minmax(0,1fr)] sm:gap-3 sm:px-5">
                                        <span class="text-xs font-medium text-muted-foreground sm:pt-0.5">Email principale</span>
                                        <a
                                            :href="`mailto:${anagrafica.email}`"
                                            class="min-w-0 text-sm font-medium text-foreground break-words hover:underline hover:underline-offset-2"
                                        >
                                            {{ anagrafica.email }}
                                        </a>
                                    </div>
                                    <div v-if="anagrafica.email_secondaria" class="grid grid-cols-1 gap-0.5 px-4 py-3 sm:grid-cols-[185px_minmax(0,1fr)] sm:gap-3 sm:px-5">
                                        <span class="text-xs font-medium text-muted-foreground sm:pt-0.5">Email secondaria</span>
                                        <a
                                            :href="`mailto:${anagrafica.email_secondaria}`"
                                            class="min-w-0 text-sm font-medium text-foreground break-words hover:underline hover:underline-offset-2"
                                        >
                                            {{ anagrafica.email_secondaria }}
                                        </a>
                                    </div>
                                    <div
                                        v-if="anagrafica.pec"
                                        data-riga-pec
                                        class="grid grid-cols-1 gap-0.5 px-4 py-3 sm:grid-cols-[185px_minmax(0,1fr)] sm:gap-3 sm:px-5"
                                    >
                                        <span class="text-xs font-medium text-muted-foreground sm:pt-0.5">PEC</span>
                                        <span class="min-w-0 text-sm font-medium text-foreground break-words">{{ anagrafica.pec }}</span>
                                    </div>
                                </div>
                                <div v-else class="px-4 py-4 text-sm text-muted-foreground sm:px-5">
                                    Nessun recapito registrato.
                                </div>
                            </section>

                            <!-- Card 1 bis: Convocazione delle assemblee, una card sua con il titolo come le altre (decisione 1448) -->
                            <section class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs" data-testid="convocazione-della-persona">
                                <div class="border-b border-border/70 px-4 py-3 sm:px-5">
                                    <h2 class="text-sm font-semibold text-foreground">Convocazione delle assemblee</h2>
                                </div>

                                <div class="divide-y divide-border/70">
                                    <div class="grid grid-cols-1 gap-0.5 px-4 py-3 sm:grid-cols-[185px_minmax(0,1fr)] sm:gap-3 sm:px-5">
                                        <span class="text-xs font-medium text-muted-foreground sm:pt-0.5">Come si convoca</span>
                                        <span class="min-w-0 text-sm font-medium text-foreground">
                                            {{ mezzoDellaPersona ?? 'Lo propone il programma dai dati' }}
                                        </span>
                                    </div>
                                    <div class="grid grid-cols-1 gap-0.5 px-4 py-3 sm:grid-cols-[185px_minmax(0,1fr)] sm:gap-3 sm:px-5">
                                        <span class="text-xs font-medium text-muted-foreground sm:pt-0.5">PEC comunicata dalla persona il</span>
                                        <span class="min-w-0 text-sm font-medium text-foreground tabular-nums">
                                            {{ pecComunicataIl ? giornoItaliano(pecComunicataIl) : 'non registrato' }}
                                        </span>
                                    </div>
                                    <div
                                        v-if="assemblee_riepilogo"
                                        class="grid grid-cols-1 gap-0.5 px-4 py-3 sm:grid-cols-[185px_minmax(0,1fr)] sm:gap-3 sm:px-5"
                                    >
                                        <span class="text-xs font-medium text-muted-foreground sm:pt-0.5">Assemblee</span>
                                        <div class="flex min-w-0 flex-col items-start gap-1 text-sm font-medium text-foreground" data-testid="riga-assemblee">
                                            <template v-if="assemblee_riepilogo.totale === 0">Nessuna assemblea, per ora</template>
                                            <template v-else>
                                                <span class="tabular-nums">
                                                    {{ assemblee_riepilogo.totale }} {{ assemblee_riepilogo.totale === 1 ? 'assemblea' : 'assemblee' }} in {{ assemblee_riepilogo.condomini }}
                                                    {{ assemblee_riepilogo.condomini === 1 ? 'condominio' : 'condomini' }}<template v-if="assemblee_riepilogo.ultima"> · l'ultima il {{ assemblee_riepilogo.ultima }}</template>
                                                </span>
                                                <Link
                                                    :href="generatePath('anagrafiche/:anagrafica/assemblee', { anagrafica: anagrafica.id })"
                                                    class="text-[13px] font-semibold text-sky-700 underline underline-offset-2 hover:text-sky-800 dark:text-sky-300 dark:hover:text-sky-200"
                                                >
                                                    Vedi le sue assemblee
                                                </Link>
                                            </template>
                                        </div>
                                    </div>
                                </div>
                            </section>

                            <!-- Card 2: Unità immobiliari (quote all'italiana, condominio in un badge) -->
                            <section data-card-unita class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                                <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 sm:px-5">
                                    <h2 class="text-sm font-semibold text-foreground">Unità immobiliari</h2>
                                    <BadgeElenco
                                        v-if="immobili.length > 0"
                                        class="border-border bg-muted text-muted-foreground tabular-nums"
                                    >
                                        {{ immobili.length }} {{ immobili.length === 1 ? 'unità' : 'unità' }}
                                    </BadgeElenco>
                                </div>

                                <div v-if="immobili.length > 0" class="divide-y divide-border/70">
                                    <article
                                        v-for="unita in immobili"
                                        :key="unita.id"
                                        class="space-y-1.5 px-4 py-3 sm:px-5"
                                    >
                                        <!-- Il condominio accanto all'interno, sulla stessa riga (Vincenzo, 19/12): una riga in meno per unità. -->
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-sm font-semibold text-foreground">{{ unita.etichetta }}</span>
                                            <BadgeElenco v-if="unita.condominio" data-campo="condominio" tono="bianco">{{ unita.condominio }}</BadgeElenco>
                                            <BadgeElenco
                                                v-if="!unita.attivo"
                                                tono="ambra"
                                            >
                                                non attivo
                                            </BadgeElenco>
                                        </div>

                                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs">
                                            <span class="inline-flex items-baseline gap-1.5">
                                                <span class="text-muted-foreground">Tipo</span>
                                                <span class="font-semibold text-foreground">{{ etichettaRuolo(unita.tipologia) }}</span>
                                            </span>
                                            <span v-if="formattaQuota(unita.quota) !== null" class="inline-flex items-baseline gap-1.5">
                                                <span class="text-muted-foreground">Quota</span>
                                                <span class="font-semibold text-foreground tabular-nums">{{ formattaQuota(unita.quota) }}&#160;%</span>
                                            </span>
                                            <span v-if="formattaDataUnita(unita.data_inizio) && formattaDataUnita(unita.data_fine)" class="inline-flex items-baseline gap-1.5">
                                                <span class="text-muted-foreground">Periodo</span>
                                                <span class="font-semibold text-foreground tabular-nums">{{ formattaDataUnita(unita.data_inizio) }} – {{ formattaDataUnita(unita.data_fine) }}</span>
                                            </span>
                                            <span v-else-if="formattaDataUnita(unita.data_inizio)" class="inline-flex items-baseline gap-1.5">
                                                <span class="text-muted-foreground">Dal</span>
                                                <span class="font-semibold text-foreground tabular-nums">{{ formattaDataUnita(unita.data_inizio) }}</span>
                                            </span>
                                        </div>
                                    </article>
                                </div>
                                <div v-else class="px-4 py-4 text-sm text-muted-foreground sm:px-5">
                                    Non è collegata a nessuna unità.
                                </div>
                            </section>
                        </div>

                        <!-- COLONNA DESTRA: Area riservata, Documento d'identità, Condomini -->
                        <div class="min-w-0 space-y-4">
                            <!-- Card 3: Area riservata -->
                            <section class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                                <div class="border-b border-border/70 px-4 py-3">
                                    <h2 class="text-sm font-semibold text-foreground">Area riservata</h2>
                                </div>

                                <div v-if="utente">
                                    <div v-if="utente.sospeso" class="space-y-2 p-4">
                                        <BadgeElenco class="border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-300">
                                            <span class="size-1.5 rounded-full bg-amber-500" aria-hidden="true" />
                                            <span>Accesso sospeso</span>
                                        </BadgeElenco>
                                        <p class="text-xs leading-relaxed text-muted-foreground">
                                            L'account c'è, ma è sospeso: questa persona non entra finché non lo riattivi da «Utenti».
                                        </p>
                                    </div>
                                    <div v-else class="space-y-2 p-4">
                                        <BadgeElenco class="border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-300">
                                            <span class="size-1.5 rounded-full bg-emerald-500" aria-hidden="true" />
                                            <span>Ha un accesso</span>
                                        </BadgeElenco>
                                        <p class="text-xs leading-relaxed text-muted-foreground">
                                            Questa persona può entrare nel portale dei condòmini con il proprio account.
                                        </p>
                                    </div>
                                    <div class="grid grid-cols-1 gap-0.5 border-t border-border/70 px-4 py-2.5 sm:grid-cols-[90px_minmax(0,1fr)] sm:gap-2.5">
                                        <span class="text-xs font-medium text-muted-foreground">Account</span>
                                        <span class="min-w-0 truncate text-xs font-medium text-foreground" :title="utente.email">
                                            {{ utente.email }}
                                        </span>
                                    </div>
                                </div>

                                <div v-else class="space-y-2 p-4">
                                    <div class="flex items-center gap-2">
                                        <BadgeElenco class="border-border bg-muted text-muted-foreground">
                                            <span class="size-1.5 rounded-full bg-muted-foreground" aria-hidden="true" />
                                            <span>Nessun accesso</span>
                                        </BadgeElenco>

                                        <TooltipProvider :delay-duration="150">
                                            <Tooltip>
                                                <TooltipTrigger as-child>
                                                    <button
                                                        type="button"
                                                        class="inline-flex size-6 cursor-help items-center justify-center rounded-md text-muted-foreground transition-colors hover:text-foreground"
                                                        aria-label="Come si dà l'accesso"
                                                    >
                                                        <Info class="h-3.5 w-3.5" aria-hidden="true" />
                                                    </button>
                                                </TooltipTrigger>
                                                <TooltipContent>
                                                    <p class="text-xs leading-relaxed">
                                                        L'accesso si dà da <strong>Utenti</strong>: crea l'utente — o modificane uno che
                                                        esiste già — e nel campo «Anagrafica» scegli questa persona. Da quel momento la
                                                        scheda e l'account sono la stessa cosa, e questo riquadro si accende.
                                                    </p>
                                                    <p class="mt-2 text-xs leading-relaxed">
                                                        Se invece inviti qualcuno per email <strong>senza collegargli un'anagrafica</strong>,
                                                        al primo accesso il programma gliela fa compilare a lui: nasce una scheda nuova,
                                                        separata da questa.
                                                    </p>
                                                </TooltipContent>
                                            </Tooltip>
                                        </TooltipProvider>
                                    </div>
                                    <p class="text-xs leading-relaxed text-muted-foreground">
                                        Questa persona non entra nell'area riservata.
                                    </p>
                                </div>
                            </section>

                            <!-- Card 4: Documento d'identità -->
                            <section class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                                <div class="border-b border-border/70 px-4 py-3">
                                    <h2 class="text-sm font-semibold text-foreground">Documento d'identità</h2>
                                </div>

                                <div v-if="!senzaDocumento" class="divide-y divide-border/70">
                                    <div class="grid grid-cols-1 gap-0.5 px-4 py-2.5 sm:grid-cols-[95px_minmax(0,1fr)] sm:gap-2.5">
                                        <span class="text-xs font-medium text-muted-foreground">Tipo</span>
                                        <span class="min-w-0 text-sm font-medium text-foreground">{{ etichettaDocumento }}</span>
                                    </div>
                                    <div class="grid grid-cols-1 gap-0.5 px-4 py-2.5 sm:grid-cols-[95px_minmax(0,1fr)] sm:gap-2.5">
                                        <span class="text-xs font-medium text-muted-foreground">Numero</span>
                                        <span class="min-w-0 text-sm font-medium text-foreground tabular-nums">{{ documento.numero || '—' }}</span>
                                    </div>
                                    <div class="grid grid-cols-1 gap-0.5 px-4 py-2.5 sm:grid-cols-[95px_minmax(0,1fr)] sm:gap-2.5">
                                        <span class="text-xs font-medium text-muted-foreground">Scadenza</span>
                                        <span class="min-w-0 text-sm font-medium text-foreground tabular-nums">{{ scadenzaDocumento }}</span>
                                    </div>
                                </div>
                                <div v-else class="px-4 py-4 text-sm text-muted-foreground">
                                    Nessun documento registrato.
                                </div>
                            </section>

                            <!-- Card 5: Condomini -->
                            <section class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                                <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3">
                                    <h2 class="text-sm font-semibold text-foreground">Condomini</h2>
                                    <BadgeElenco
                                        v-if="condomini.length > 0"
                                        class="border-border bg-muted text-muted-foreground tabular-nums"
                                    >
                                        {{ condomini.length }}
                                    </BadgeElenco>
                                </div>

                                <div class="flex flex-wrap gap-1.5 p-4">
                                    <BadgeElenco
                                        v-for="condominio in condomini"
                                        :key="condominio.id"
                                        :as="Link"
                                        :href="route(generateRoute('gestionale.index'), { condominio: condominio.id })"
                                        tono="bianco"
                                        class="transition-colors hover:bg-muted"
                                    >
                                        {{ condominio.nome }}
                                    </BadgeElenco>
                                    <span v-if="condomini.length === 0" class="text-sm text-muted-foreground">
                                        Non è associata a nessuno stabile.
                                    </span>
                                </div>
                            </section>
                        </div>
                    </div>
                </AnagraficaLayout>
            </div>
        </div>

        <GuidaAnagraficheStudio
            :open="guidaAperta"
            variante="scheda"
            @update:open="guidaAperta = $event"
        />
    </AppLayout>
</template>
