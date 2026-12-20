<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La card di un documento nella scheda del fornitore (decisione 947), gemella di `CardDocumentoPersona.vue` senza
 * «Pubblicato»: il fornitore non ha un'area riservata, e la visibilità per ora non si mostra (decisione 947 (3)).
 *
 * - La casella sceglie il documento per le azioni in blocco della pagina (decisione 1006); `sceglibile` la toglie.
 * - Il nome scarica il file dalla rotta **del fornitore** (`admin.fornitori.documenti.download`): quella dell'archivio
 *   lavora solo sui documenti senza un proprietario. Lo scarica anche «Scarica» del menu.
 * - Il menu «…» ha «Modifica» ed «Elimina» con «Modifica anagrafiche» (`FornitorePolicy::update`, Coda 402), e
 *   «Approva» o «Togli l'approvazione» se c'è anche «Approva documenti archivio», il permesso dell'interruttore.
 * - Sul telefono «Caricato il» e «Dimensione» stanno in un cassetto chiuso che si apre con «Dettagli», e i badge vanno in fondo
 *   accanto a «Dettagli», come nelle card dell'archivio dei documenti (11/12/2026, chiesto da Vincenzo); sul computer la striscia
 *   resta sempre aperta.
 * - La descrizione su una riga al computer e su due al telefono, con «…»; quando è tagliata apre il cassetto con il testo intero
 *   (`DescrizioneTagliata`, decisione 1449). La card è una sola per i due schermi: le righe cambiano con la larghezza.
 */
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { ChevronDown, Download, FilePenLine, FileText, MoreHorizontal, ShieldCheck, ShieldOff, Trash2 } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import DescrizioneTagliata from '@/components/DescrizioneTagliata.vue';
import CasellaScelta from '@/components/moderazione/CasellaScelta.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { usePermission } from '@/composables/permissions';
import { useFormat } from '@/composables/useFormat';
import { Permission } from '@/enums/Permission';
import type { Documento } from '@/types/documenti';

const props = withDefaults(
    defineProps<{
        documento: Documento;
        fornitoreId: number | string;
        scelto?: boolean;
        sceglibile?: boolean;
    }>(),
    { scelto: false, sceglibile: true },
);

const emit = defineEmits<{
    (e: 'elimina', documento: Documento): void;
    (e: 'scegli', documento: Documento): void;
}>();

const { generateRoute, hasPermission } = usePermission();
const { formatFileSize } = useFormat();

const puoModificare = computed(() => hasPermission([Permission.EDIT_ANAGRAFICHE]));
const puoApprovare = computed(() => puoModificare.value && hasPermission([Permission.APPROVE_ARCHIVE_DOCUMENTS]));

const parametri = computed(() => ({ fornitore: props.fornitoreId, documento: props.documento.id }));
const urlScarica = computed(() => route(generateRoute('fornitori.documenti.download'), parametri.value));
const urlModifica = computed(() => route(generateRoute('fornitori.documenti.edit'), parametri.value));

function alternaApprovazione(): void {
    router.put(route(generateRoute('fornitori.documenti.toggle-approval'), parametri.value), {}, { preserveScroll: true });
}

const dataCaricamento = computed(() => props.documento.created_at_data?.trim() || null);
const dimensione = computed(() =>
    typeof props.documento.file_size === 'number' && props.documento.file_size > 0 ? formatFileSize(props.documento.file_size) : null,
);
const haStriscia = computed(() => Boolean(dataCaricamento.value || dimensione.value));

const cassettoMobileAperto = ref(false);
</script>

<template>
    <article
        :data-documento-card="documento.id"
        class="rounded-xl border bg-card shadow-2xs transition-colors"
        :class="scelto ? 'border-foreground/40' : 'border-border'"
    >
        <div class="flex items-start gap-3 px-3.5 py-3 md:items-center md:gap-4 md:px-5 md:py-3.5">
            <div v-if="sceglibile" class="pt-2.5 md:pt-0">
                <CasellaScelta :scelto="scelto" :etichetta="documento.name" @scegli="emit('scegli', documento)" />
            </div>
            <div
                class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-foreground md:size-11"
                aria-hidden="true"
            >
                <FileText class="size-4 md:size-[18px]" />
            </div>

            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <a
                        :href="urlScarica"
                        data-azione="scarica-documento"
                        class="text-sm font-semibold break-words text-foreground hover:underline hover:underline-offset-2"
                        >{{ documento.name }}</a
                    >
                    <BadgeElenco
                        v-if="documento.mime_type"
                        data-badge-tipo
                        tono="neutro" class="uppercase max-md:hidden"
                    >
                        {{ documento.mime_type }}
                    </BadgeElenco>
                    <BadgeElenco
                        v-if="documento.is_approved === false"
                        data-stato-documento="da-approvare"
                        tono="ambra"
                        class="max-md:hidden"
                    >
                        Da approvare
                    </BadgeElenco>
                </div>
                <DescrizioneTagliata
                    v-if="documento.description"
                    data-descrizione-documento
                    class="mt-1"
                    :testo="documento.description"
                    :sottotitolo="documento.name"
                    :righe="1"
                    :righe-al-telefono="2"
                />

                <!-- Sul telefono, in fondo i badge e «Dettagli», come nelle card dell'archivio dei documenti -->
                <div
                    v-if="documento.mime_type || documento.is_approved === false || haStriscia"
                    data-riga-telefono
                    class="mt-2.5 flex items-center justify-between gap-2 md:hidden"
                >
                    <div class="flex flex-wrap items-center gap-1.5">
                        <BadgeElenco v-if="documento.mime_type" tono="neutro" class="uppercase">
                            {{ documento.mime_type }}
                        </BadgeElenco>
                        <BadgeElenco v-if="documento.is_approved === false" tono="ambra">
                            Da approvare
                        </BadgeElenco>
                    </div>

                    <button
                        v-if="haStriscia"
                        type="button"
                        data-cassetto-mobile-toggle
                        :aria-expanded="cassettoMobileAperto ? 'true' : 'false'"
                        class="inline-flex h-7 shrink-0 cursor-pointer items-center gap-1 rounded-md px-2 text-xs font-medium text-muted-foreground transition-colors hover:bg-muted/60 hover:text-foreground"
                        @click="cassettoMobileAperto = !cassettoMobileAperto"
                    >
                        <span>{{ cassettoMobileAperto ? 'Nascondi' : 'Dettagli' }}</span>
                        <ChevronDown class="size-3.5 transition-transform" :class="cassettoMobileAperto ? 'rotate-180' : ''" aria-hidden="true" />
                    </button>
                </div>
            </div>

            <DropdownMenu v-if="puoModificare">
                <DropdownMenuTrigger as-child>
                    <button
                        type="button"
                        data-azione="menu-documento"
                        :aria-label="`Azioni per ${documento.name}`"
                        class="inline-flex size-[30px] shrink-0 cursor-pointer items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                    >
                        <MoreHorizontal class="size-4" aria-hidden="true" />
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="w-[200px]">
                    <DropdownMenuItem as-child class="cursor-pointer">
                        <a :href="urlScarica" data-azione-menu="scarica" class="flex items-center gap-2">
                            <Download class="size-4 shrink-0" aria-hidden="true" />
                            <span>Scarica</span>
                        </a>
                    </DropdownMenuItem>
                    <DropdownMenuItem as-child class="cursor-pointer">
                        <Link :href="urlModifica" data-azione-menu="modifica" class="flex items-center gap-2">
                            <FilePenLine class="size-4 shrink-0" aria-hidden="true" />
                            <span>Modifica</span>
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuItem v-if="puoApprovare" data-azione-menu="approvazione" class="cursor-pointer" @select="alternaApprovazione">
                        <ShieldOff v-if="documento.is_approved" class="size-4 shrink-0" aria-hidden="true" />
                        <ShieldCheck v-else class="size-4 shrink-0" aria-hidden="true" />
                        <span>{{ documento.is_approved ? 'Togli l’approvazione' : 'Approva' }}</span>
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem
                        data-azione-menu="elimina"
                        class="cursor-pointer text-red-600 focus:text-red-600 dark:text-red-400"
                        @select="emit('elimina', documento)"
                    >
                        <Trash2 class="size-4 shrink-0" aria-hidden="true" />
                        <span>Elimina</span>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>

        <div
            v-if="haStriscia"
            data-striscia
            class="hidden flex-wrap items-center gap-x-2.5 gap-y-1 rounded-b-xl border-t border-border/60 bg-muted/40 px-5 py-2 text-xs text-muted-foreground md:flex dark:bg-zinc-900/50"
        >
            <span v-if="dataCaricamento" class="inline-flex items-center gap-1.5">
                <span>Caricato il</span>
                <strong class="font-medium text-foreground/90 tabular-nums">{{ dataCaricamento }}</strong>
            </span>
            <span v-if="dataCaricamento && dimensione" aria-hidden="true">·</span>
            <span v-if="dimensione" class="inline-flex items-center gap-1.5">
                <span>Dimensione</span>
                <strong class="font-medium text-foreground/90 tabular-nums">{{ dimensione }}</strong>
            </span>
        </div>

        <!-- Cassetto mobile aperto, come nelle card dell'archivio dei documenti -->
        <div
            v-if="cassettoMobileAperto && haStriscia"
            data-cassetto-mobile-contenuto
            class="rounded-b-xl border-t border-border/60 bg-muted/40 px-3.5 py-3 text-xs text-muted-foreground md:hidden dark:bg-zinc-900/50"
        >
            <dl class="space-y-1.5">
                <div v-if="dataCaricamento" class="flex items-center justify-between gap-3" data-cassetto-voce="caricato">
                    <dt class="shrink-0 text-muted-foreground">Caricato il</dt>
                    <dd class="min-w-0 text-right"><strong class="font-medium text-foreground/90 tabular-nums">{{ dataCaricamento }}</strong></dd>
                </div>
                <div v-if="dimensione" class="flex items-center justify-between gap-3" data-cassetto-voce="dimensione">
                    <dt class="shrink-0 text-muted-foreground">Dimensione</dt>
                    <dd class="min-w-0 text-right"><strong class="font-medium text-foreground/90 tabular-nums">{{ dimensione }}</strong></dd>
                </div>
            </dl>
        </div>
    </article>
</template>
