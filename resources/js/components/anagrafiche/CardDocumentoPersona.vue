<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La card di un documento nella linguetta «Documenti» della persona.
 *
 * - La casella sceglie il documento per le azioni in blocco della pagina (decisione 1006); `sceglibile` la toglie.
 * - Il nome scarica il file dalla rotta **della persona** (`anagrafiche.documenti.download`, decisione 1006): quella
 *   dell'archivio lavora solo sui documenti senza un proprietario. Lo scarica anche «Scarica» del menu.
 * - Il menu «…» ha «Modifica» ed «Elimina» con «Modifica anagrafiche» (Coda 402).
 * - Sul telefono «Caricato il» e «Dimensione» stanno in un cassetto chiuso che si apre con «Dettagli», come nelle card
 *   dell'archivio dei documenti (11/12/2026, chiesto da Vincenzo); sul computer la striscia resta sempre aperta.
 * - La descrizione su una riga al computer e su due al telefono, con «…»; quando è tagliata apre il cassetto con il testo intero
 *   (`DescrizioneTagliata`, decisione 1449).
 */
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ChevronDown, Download, FilePenLine, FileText, MoreHorizontal, Trash2 } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import DescrizioneTagliata from '@/components/DescrizioneTagliata.vue';
import CasellaScelta from '@/components/moderazione/CasellaScelta.vue';
import { Button } from '@/components/ui/button';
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
import { CLASSE_MENU_CARD } from '@/lib/cardElenco';
import type { Documento } from '@/types/documenti';

const props = withDefaults(
    defineProps<{
        documento: Documento;
        anagraficaId: number;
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

// Coda 402: modificare ed eliminare un documento della persona chiedono «Modifica anagrafiche».
const puoModificare = computed(() => hasPermission([Permission.EDIT_ANAGRAFICHE]));

const urlScarica = computed(() =>
    route(generateRoute('anagrafiche.documenti.download'), {
        anagrafica: props.anagraficaId,
        documento: props.documento.id,
    }),
);

const urlModifica = computed(() =>
    route(generateRoute('anagrafiche.documenti.edit'), {
        anagrafica: props.anagraficaId,
        documento: props.documento.id,
    }),
);

const dataCaricamento = computed(() => {
    const valore = props.documento.created_at_data?.trim();
    return valore ? valore : null;
});

const dimensioneFormattata = computed(() => {
    if (typeof props.documento.file_size !== 'number' || props.documento.file_size <= 0) {
        return null;
    }
    return formatFileSize(props.documento.file_size);
});

const haStriscia = computed(() => Boolean(dataCaricamento.value || dimensioneFormattata.value));

const cassettoMobileAperto = ref(false);
</script>

<template>
    <article
        :data-documento-card="documento.id"
        class="rounded-xl border bg-card shadow-2xs transition-colors"
        :class="scelto ? 'border-foreground/40' : 'border-border hover:border-border/80'"
    >
        <!-- DESKTOP (md+) -->
        <div class="hidden md:block">
            <div
                class="flex items-center gap-4 px-5 py-3.5 transition-colors hover:bg-muted/35"
                :class="haStriscia ? 'rounded-t-xl' : 'rounded-xl'"
            >
                <CasellaScelta v-if="sceglibile" :scelto="scelto" :etichetta="documento.name" @scegli="emit('scegli', documento)" />

                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-foreground"
                    aria-hidden="true"
                >
                    <FileText class="size-[18px]" />
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <a
                            :href="urlScarica"
                            data-azione="scarica-documento"
                            :title="`Scarica ${documento.name}`"
                            class="text-sm font-semibold break-words text-foreground underline-offset-2 hover:underline"
                        >
                            {{ documento.name }}
                        </a>
                        <BadgeElenco
                            v-if="documento.mime_type"
                            data-badge-tipo
                            tono="neutro" class="uppercase"
                        >
                            {{ documento.mime_type }}
                        </BadgeElenco>
                    </div>

                    <DescrizioneTagliata
                        v-if="documento.description"
                        data-descrizione-documento
                        class="mt-1"
                        :testo="documento.description"
                        :sottotitolo="documento.name"
                    />
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <BadgeElenco
                        v-if="documento.is_published"
                        data-stato-documento="pubblicato"
                        tono="verde"
                    >
                        Pubblicato
                    </BadgeElenco>
                    <BadgeElenco
                        v-else
                        data-stato-documento="non-pubblicato"
                        class="border-border bg-muted text-muted-foreground"
                    >
                        Non pubblicato
                    </BadgeElenco>

                    <div v-if="puoModificare" class="shrink-0">
                        <DropdownMenu>
                            <DropdownMenuTrigger as-child>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    data-azione="menu-documento"
                                    :class="CLASSE_MENU_CARD"
                                    :aria-label="`Azioni per ${documento.name}`"
                                >
                                    <MoreHorizontal class="size-4" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="end"
                                class="w-[175px] rounded-[10px] border-border bg-card p-1 shadow-sm"
                            >
                                <DropdownMenuItem
                                    as-child
                                    class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                >
                                    <a :href="urlScarica" data-azione-menu="scarica" class="flex items-center gap-2">
                                        <Download class="size-3.5 shrink-0" />
                                        <span>Scarica</span>
                                    </a>
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    as-child
                                    class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                >
                                    <Link
                                        :href="urlModifica"
                                        data-azione-menu="modifica"
                                        class="flex items-center gap-2"
                                    >
                                        <FilePenLine class="size-3.5 shrink-0" />
                                        <span>Modifica</span>
                                    </Link>
                                </DropdownMenuItem>
                                <DropdownMenuSeparator class="my-1" />
                                <DropdownMenuItem
                                    data-azione-menu="elimina"
                                    class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium text-destructive focus:text-destructive [&>svg]:size-3.5"
                                    @click="emit('elimina', documento)"
                                >
                                    <Trash2 class="size-3.5 shrink-0" />
                                    <span>Elimina</span>
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>
            </div>

            <div
                v-if="haStriscia"
                data-striscia-desktop
                class="flex flex-wrap items-center gap-x-2.5 gap-y-1 rounded-b-xl border-t border-border/60 bg-muted/40 px-5 py-2 text-xs text-muted-foreground dark:bg-zinc-900/50"
            >
                <span v-if="dataCaricamento" class="inline-flex items-center gap-1.5">
                    <span>Caricato il</span>
                    <strong class="font-medium text-foreground/90 tabular-nums">{{ dataCaricamento }}</strong>
                </span>
                <span v-if="dataCaricamento && dimensioneFormattata" aria-hidden="true">·</span>
                <span v-if="dimensioneFormattata" class="inline-flex items-center gap-1.5">
                    <span>Dimensione</span>
                    <strong class="font-medium text-foreground/90 tabular-nums">{{ dimensioneFormattata }}</strong>
                </span>
            </div>
        </div>

        <!-- MOBILE (< md) -->
        <div class="md:hidden">
            <div :class="cassettoMobileAperto && haStriscia ? 'rounded-t-xl' : 'rounded-xl'" class="px-3.5 py-3">
                <div class="flex items-start gap-2.5">
                    <div v-if="sceglibile" class="pt-2.5">
                        <CasellaScelta :scelto="scelto" :etichetta="documento.name" @scegli="emit('scegli', documento)" />
                    </div>
                    <div
                        class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-foreground"
                        aria-hidden="true"
                    >
                        <FileText class="size-4" />
                    </div>

                    <div class="min-w-0 flex-1">
                        <a
                            :href="urlScarica"
                            :title="`Scarica ${documento.name}`"
                            class="text-sm leading-snug font-semibold break-words text-foreground underline-offset-2 hover:underline"
                        >
                            {{ documento.name }}
                        </a>
                    </div>

                    <div v-if="puoModificare" class="shrink-0">
                        <DropdownMenu>
                            <DropdownMenuTrigger as-child>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    :class="CLASSE_MENU_CARD"
                                    :aria-label="`Azioni per ${documento.name}`"
                                >
                                    <MoreHorizontal class="size-4" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="end"
                                class="w-[175px] rounded-[10px] border-border bg-card p-1 shadow-sm"
                            >
                                <DropdownMenuItem
                                    as-child
                                    class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                >
                                    <a :href="urlScarica" class="flex items-center gap-2">
                                        <Download class="size-3.5 shrink-0" />
                                        <span>Scarica</span>
                                    </a>
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    as-child
                                    class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                >
                                    <Link :href="urlModifica" class="flex items-center gap-2">
                                        <FilePenLine class="size-3.5 shrink-0" />
                                        <span>Modifica</span>
                                    </Link>
                                </DropdownMenuItem>
                                <DropdownMenuSeparator class="my-1" />
                                <DropdownMenuItem
                                    class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium text-destructive focus:text-destructive [&>svg]:size-3.5"
                                    @click="emit('elimina', documento)"
                                >
                                    <Trash2 class="size-3.5 shrink-0" />
                                    <span>Elimina</span>
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>

                <DescrizioneTagliata
                    v-if="documento.description"
                    class="mt-2"
                    :testo="documento.description"
                    :sottotitolo="documento.name"
                    :righe="2"
                />

                <!-- In fondo i badge e «Dettagli», come nelle card dell'archivio dei documenti -->
                <div class="mt-2.5 flex items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <BadgeElenco
                            v-if="documento.mime_type"
                            tono="neutro" class="uppercase"
                        >
                            {{ documento.mime_type }}
                        </BadgeElenco>
                        <BadgeElenco
                            v-if="documento.is_published"
                            tono="verde"
                        >
                            Pubblicato
                        </BadgeElenco>
                        <BadgeElenco
                            v-else
                            class="border-border bg-muted text-muted-foreground"
                        >
                            Non pubblicato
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

            <!-- Cassetto mobile aperto, come nelle card dell'archivio dei documenti -->
            <div
                v-if="cassettoMobileAperto && haStriscia"
                data-striscia-mobile
                data-cassetto-mobile-contenuto
                class="rounded-b-xl border-t border-border/60 bg-muted/40 px-3.5 py-3 text-xs text-muted-foreground dark:bg-zinc-900/50"
            >
                <dl class="space-y-1.5">
                    <div v-if="dataCaricamento" class="flex items-center justify-between gap-3" data-cassetto-voce="caricato">
                        <dt class="shrink-0 text-muted-foreground">Caricato il</dt>
                        <dd class="min-w-0 text-right"><strong class="font-medium text-foreground/90 tabular-nums">{{ dataCaricamento }}</strong></dd>
                    </div>
                    <div v-if="dimensioneFormattata" class="flex items-center justify-between gap-3" data-cassetto-voce="dimensione">
                        <dt class="shrink-0 text-muted-foreground">Dimensione</dt>
                        <dd class="min-w-0 text-right"><strong class="font-medium text-foreground/90 tabular-nums">{{ dimensioneFormattata }}</strong></dd>
                    </div>
                </dl>
            </div>
        </div>
    </article>
</template>
