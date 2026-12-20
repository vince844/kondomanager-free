<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Un documento dell'archivio dello studio nell'elenco a card (decisioni 927 e 933), sul modello di `CardDocumentoPersona`.
 *
 * - Il nome apre «Modifica» a chi può modificarlo; agli altri scarica il PDF.
 * - Lo stato: «Da approvare» da solo se il documento aspetta l'approvazione, altrimenti «Pubblicato» o «Non pubblicato».
 *   Approvare lo pubblica (`ScaricaEApprovaDocumento::alternaLApprovazione`), quindi «Pubblicato» accanto a «Da approvare»
 *   direbbe una cosa che i condòmini non vedono.
 * - Il menu «…»: Scarica, Modifica, «Sposta in», Approva o «Togli l'approvazione», Elimina, ognuno con il suo permesso.
 *   «Sposta in» (decisione 1356) elenca le categorie, con la spunta su quelle del documento: un clic e resta solo in quella
 *   scelta; c'è dove la pagina passa le categorie, con il permesso di modificarlo. Modifica ed Elimina
 *   valgono anche con «Modifica/Elimina propri documenti archivio» sui documenti caricati da chi guarda, come la policy.
 * - Le categorie (`BadgeCategorie`): il nome se è una, il contatore (l'etichetta e il numero) con il cassetto se sono di più, così la card resta su
 *   una riga anche con molte categorie (11/12/2026, chiesto da Vincenzo).
 * - La striscia: quando e da chi, quanto pesa, per quali condomini e persone, quante versioni di prima. Sul telefono sta in un cassetto
 *   che si apre con «Dettagli», come nelle card di comunicazioni e segnalazioni (11/12/2026, chiesto da Vincenzo).
 * - La descrizione su una riga al computer e su due al telefono, con «…»; quando è tagliata apre il cassetto con il testo intero
 *   (`DescrizioneTagliata`, decisione 1449).
 */
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Check, ChevronDown, CircleCheck, Download, EyeOff, FilePenLine, FileText, FolderInput, MoreHorizontal, Trash2 } from 'lucide-vue-next';
import BadgeCondomini from '@/components/BadgeCondomini.vue';
import BadgeElenco from '@/components/BadgeElenco.vue';
import DescrizioneTagliata from '@/components/DescrizioneTagliata.vue';
import BadgeCategorie from '@/components/documenti/BadgeCategorie.vue';
import CasellaScelta from '@/components/moderazione/CasellaScelta.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuSub,
    DropdownMenuSubContent,
    DropdownMenuSubTrigger,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { usePermission } from '@/composables/permissions';
import { useFormat } from '@/composables/useFormat';
import { Permission } from '@/enums/Permission';
import { CLASSE_MENU_CARD } from '@/lib/cardElenco';
import type { Documento } from '@/types/documenti';

const props = defineProps<{
    documento: Documento;
    // Le azioni in blocco dell'elenco (decisione 946): la casella c'è solo dove la pagina sceglie.
    sceglibile?: boolean;
    scelto?: boolean;
    /** Le categorie di «Sposta in» (decisione 1356): senza, la voce non c'è. */
    categorie?: Array<{ id: number; name: string }>;
}>();

const emit = defineEmits<{
    (e: 'scegli', documento: Documento): void;
    (e: 'elimina', documento: Documento): void;
    (e: 'approvazione', documento: Documento): void;
    (e: 'sposta', documento: Documento, categoriaId: number): void;
}>();

const { generateRoute, hasPermission } = usePermission();
const { formatFileSize } = useFormat();
const page = usePage<{ auth?: { user?: { id?: number } } }>();

const mio = computed(() => {
    const io = page.props.auth?.user?.id;
    return io !== undefined && io !== null && props.documento.created_by?.user?.id === io;
});

const puoModificare = computed(
    () => hasPermission([Permission.EDIT_ARCHIVE_DOCUMENTS]) || (mio.value && hasPermission([Permission.EDIT_OWN_ARCHIVE_DOCUMENTS])),
);
const puoEliminare = computed(
    () => hasPermission([Permission.DELETE_ARCHIVE_DOCUMENTS]) || (mio.value && hasPermission([Permission.DELETE_OWN_ARCHIVE_DOCUMENTS])),
);
const puoApprovare = computed(() => hasPermission([Permission.APPROVE_ARCHIVE_DOCUMENTS]));

const categorieDelDocumento = computed(() => new Set((props.documento.categorie ?? []).map((c) => Number(c.id))));
// Già solo lì: la voce c'è, con la spunta, ma non fa niente.
const soloLi = (id: number) => categorieDelDocumento.value.size === 1 && categorieDelDocumento.value.has(id);

const urlModifica = computed(() => route(generateRoute('documenti.edit'), { documento: props.documento.id }));
const urlScarica = computed(() => route(generateRoute('documenti.download'), { documento: props.documento.id }));

const stato = computed<'da-approvare' | 'pubblicato' | 'non-pubblicato'>(() => {
    if (!props.documento.is_approved) return 'da-approvare';
    return props.documento.is_published ? 'pubblicato' : 'non-pubblicato';
});

const autore = computed(() => props.documento.created_by?.user?.name?.trim() || null);
const dataCaricamento = computed(() => props.documento.created_at_data?.trim() || null);

const dimensione = computed(() => {
    const byte = props.documento.file_size;
    return typeof byte === 'number' && byte > 0 ? formatFileSize(byte) : null;
});

const condomini = computed(() =>
    ((props.documento.condomini?.options ?? []) as Array<{ label?: string; nome?: string }>)
        .map((c) => c.label ?? c.nome ?? '')
        .filter(Boolean),
);

const persone = computed(() =>
    ((props.documento.anagrafiche ?? []) as Array<{ nome?: string }>).map((a) => a.nome ?? '').filter(Boolean),
);

const versioni = computed(() => Number(props.documento.versioni_count ?? 0));

/** Sul telefono la striscia è chiusa: si apre con «Dettagli» sotto la card. */
const cassettoMobileAperto = ref(false);

interface VoceStriscia {
    chiave: string;
    etichetta: string;
    valore: string;
    autore?: string | null;
    cifre?: boolean;
    /** I nomi dei condomìni: la voce si mostra in badge, senza l'etichetta (decisione 997 (5)). */
    badge?: string[];
}

const striscia = computed<VoceStriscia[]>(() => {
    const voci: VoceStriscia[] = [];
    if (condomini.value.length > 0) {
        voci.push({
            chiave: 'condomini',
            etichetta: condomini.value.length === 1 ? 'Condominio' : 'Condomini',
            valore: condomini.value.join(', '),
            badge: condomini.value,
        });
    }
    if (dataCaricamento.value) {
        voci.push({ chiave: 'caricato', etichetta: 'Caricato il', valore: dataCaricamento.value, autore: autore.value, cifre: true });
    }
    if (dimensione.value) voci.push({ chiave: 'dimensione', etichetta: 'Dimensione', valore: dimensione.value, cifre: true });
    if (persone.value.length > 0) voci.push({ chiave: 'persone', etichetta: 'Solo per', valore: persone.value.join(', ') });
    if (versioni.value > 0) voci.push({ chiave: 'versioni', etichetta: 'Versioni di prima', valore: String(versioni.value), cifre: true });
    return voci;
});
</script>

<template>
    <article
        :data-documento-card="documento.id"
        :data-stato="stato"
        class="rounded-xl border bg-card shadow-2xs transition-colors"
        :class="scelto ? 'border-foreground/40' : 'border-border hover:border-border/80'"
    >
        <!-- DESKTOP (md+) -->
        <div class="hidden md:block">
            <div
                class="flex items-center gap-4 px-5 py-3.5 transition-colors hover:bg-muted/35"
                :class="striscia.length > 0 ? 'rounded-t-xl' : 'rounded-xl'"
            >
                <CasellaScelta
                    v-if="sceglibile"
                    :scelto="Boolean(scelto)"
                    :etichetta="documento.name"
                    @scegli="emit('scegli', documento)"
                />

                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-foreground"
                    aria-hidden="true"
                >
                    <FileText class="size-[18px]" />
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <Link
                            v-if="puoModificare"
                            :href="urlModifica"
                            data-nome-documento
                            class="text-sm font-semibold break-words text-foreground underline-offset-2 hover:underline"
                        >
                            {{ documento.name }}
                        </Link>
                        <a
                            v-else
                            :href="urlScarica"
                            data-nome-documento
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
                        <BadgeCategorie :categorie="documento.categorie" :sottotitolo="documento.name" />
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
                        v-if="stato === 'da-approvare'"
                        data-stato-documento="da-approvare"
                        class="border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800/50 dark:bg-amber-500/15 dark:text-amber-300"
                    >
                        Da approvare
                    </BadgeElenco>
                    <BadgeElenco
                        v-else-if="stato === 'pubblicato'"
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
                        <DropdownMenuContent align="end" class="w-[195px] rounded-[10px] border-border bg-card p-1 shadow-sm">
                            <DropdownMenuItem as-child class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5">
                                <a :href="urlScarica" data-azione-menu="scarica" class="flex items-center gap-2">
                                    <Download class="size-3.5 shrink-0" />
                                    <span>Scarica</span>
                                </a>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                v-if="puoModificare"
                                as-child
                                class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                            >
                                <Link :href="urlModifica" data-azione-menu="modifica" class="flex items-center gap-2">
                                    <FilePenLine class="size-3.5 shrink-0" />
                                    <span>Modifica</span>
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuSub v-if="puoModificare && (categorie ?? []).length > 0">
                                <DropdownMenuSubTrigger
                                    data-azione-menu="sposta"
                                    class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                >
                                    <FolderInput class="size-3.5 shrink-0" />
                                    <span>Sposta in</span>
                                </DropdownMenuSubTrigger>
                                <DropdownMenuSubContent data-menu-sposta class="max-h-72 w-52 overflow-y-auto rounded-[10px] border-border bg-card p-1 shadow-sm">
                                    <DropdownMenuItem
                                        v-for="c in categorie"
                                        :key="c.id"
                                        :data-verso="c.id"
                                        :disabled="soloLi(c.id)"
                                        class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium"
                                        @select="emit('sposta', documento, c.id)"
                                    >
                                        <Check v-if="categorieDelDocumento.has(c.id)" class="size-3.5 shrink-0" aria-hidden="true" />
                                        <span v-else class="size-3.5 shrink-0" aria-hidden="true" />
                                        <span class="min-w-0 truncate">{{ c.name }}</span>
                                    </DropdownMenuItem>
                                </DropdownMenuSubContent>
                            </DropdownMenuSub>
                            <DropdownMenuItem
                                v-if="puoApprovare"
                                :data-azione-menu="documento.is_approved ? 'togli-approvazione' : 'approva'"
                                class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                @click="emit('approvazione', documento)"
                            >
                                <EyeOff v-if="documento.is_approved" class="size-3.5 shrink-0" />
                                <CircleCheck v-else class="size-3.5 shrink-0" />
                                <span>{{ documento.is_approved ? 'Togli l’approvazione' : 'Approva' }}</span>
                            </DropdownMenuItem>
                            <template v-if="puoEliminare">
                                <DropdownMenuSeparator class="my-1" />
                                <DropdownMenuItem
                                    data-azione-menu="elimina"
                                    class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium text-destructive focus:text-destructive [&>svg]:size-3.5"
                                    @click="emit('elimina', documento)"
                                >
                                    <Trash2 class="size-3.5 shrink-0" />
                                    <span>Elimina</span>
                                </DropdownMenuItem>
                            </template>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>

            <div
                v-if="striscia.length > 0"
                data-striscia-desktop
                class="flex flex-wrap items-center gap-x-2.5 gap-y-1 rounded-b-xl border-t border-border/60 bg-muted/40 px-5 py-2 text-xs text-muted-foreground dark:bg-zinc-900/50"
            >
                <template v-for="(voce, indice) in striscia" :key="voce.chiave">
                    <span v-if="indice > 0" aria-hidden="true">·</span>
                    <BadgeCondomini v-if="voce.badge" :nomi="voce.badge" titolo="Condomini del documento" :sottotitolo="documento.name" :data-striscia-voce="voce.chiave" />
                    <span v-else class="inline-flex flex-wrap items-center gap-x-1.5" :data-striscia-voce="voce.chiave">
                        <span>{{ voce.etichetta }}</span>
                        <strong class="font-medium text-foreground/90" :class="voce.cifre ? 'tabular-nums' : ''">{{ voce.valore }}</strong>
                        <template v-if="voce.autore">
                            <span>da</span>
                            <strong class="font-medium text-foreground/90">{{ voce.autore }}</strong>
                        </template>
                    </span>
                </template>
            </div>
        </div>

        <!-- MOBILE (< md) -->
        <div class="md:hidden">
            <div :class="cassettoMobileAperto ? 'rounded-t-xl' : 'rounded-xl'" class="px-3.5 py-3">
                <div class="flex items-start gap-2.5">
                    <div v-if="sceglibile" class="pt-2.5">
                        <CasellaScelta :scelto="Boolean(scelto)" :etichetta="documento.name" @scegli="emit('scegli', documento)" />
                    </div>
                    <div
                        class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-foreground"
                        aria-hidden="true"
                    >
                        <FileText class="size-4" />
                    </div>

                    <div class="min-w-0 flex-1">
                        <Link
                            v-if="puoModificare"
                            :href="urlModifica"
                            class="block text-sm leading-snug font-semibold break-words text-foreground underline-offset-2 hover:underline"
                        >
                            {{ documento.name }}
                        </Link>
                        <a
                            v-else
                            :href="urlScarica"
                            class="block text-sm leading-snug font-semibold break-words text-foreground underline-offset-2 hover:underline"
                        >
                            {{ documento.name }}
                        </a>
                    </div>

                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                class="size-8 shrink-0 cursor-pointer"
                                :aria-label="`Azioni per ${documento.name}`"
                            >
                                <MoreHorizontal class="size-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-[195px] rounded-[10px] border-border bg-card p-1 shadow-sm">
                            <DropdownMenuItem as-child class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5">
                                <a :href="urlScarica" class="flex items-center gap-2">
                                    <Download class="size-3.5 shrink-0" />
                                    <span>Scarica</span>
                                </a>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                v-if="puoModificare"
                                as-child
                                class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                            >
                                <Link :href="urlModifica" class="flex items-center gap-2">
                                    <FilePenLine class="size-3.5 shrink-0" />
                                    <span>Modifica</span>
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuSub v-if="puoModificare && (categorie ?? []).length > 0">
                                <DropdownMenuSubTrigger
                                    data-azione-menu="sposta"
                                    class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                >
                                    <FolderInput class="size-3.5 shrink-0" />
                                    <span>Sposta in</span>
                                </DropdownMenuSubTrigger>
                                <DropdownMenuSubContent data-menu-sposta class="max-h-72 w-52 overflow-y-auto rounded-[10px] border-border bg-card p-1 shadow-sm">
                                    <DropdownMenuItem
                                        v-for="c in categorie"
                                        :key="c.id"
                                        :data-verso="c.id"
                                        :disabled="soloLi(c.id)"
                                        class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium"
                                        @select="emit('sposta', documento, c.id)"
                                    >
                                        <Check v-if="categorieDelDocumento.has(c.id)" class="size-3.5 shrink-0" aria-hidden="true" />
                                        <span v-else class="size-3.5 shrink-0" aria-hidden="true" />
                                        <span class="min-w-0 truncate">{{ c.name }}</span>
                                    </DropdownMenuItem>
                                </DropdownMenuSubContent>
                            </DropdownMenuSub>
                            <DropdownMenuItem
                                v-if="puoApprovare"
                                class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                @click="emit('approvazione', documento)"
                            >
                                <EyeOff v-if="documento.is_approved" class="size-3.5 shrink-0" />
                                <CircleCheck v-else class="size-3.5 shrink-0" />
                                <span>{{ documento.is_approved ? 'Togli l’approvazione' : 'Approva' }}</span>
                            </DropdownMenuItem>
                            <template v-if="puoEliminare">
                                <DropdownMenuSeparator class="my-1" />
                                <DropdownMenuItem
                                    class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium text-destructive focus:text-destructive [&>svg]:size-3.5"
                                    @click="emit('elimina', documento)"
                                >
                                    <Trash2 class="size-3.5 shrink-0" />
                                    <span>Elimina</span>
                                </DropdownMenuItem>
                            </template>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>

                <DescrizioneTagliata
                    v-if="documento.description"
                    class="mt-2"
                    :testo="documento.description"
                    :sottotitolo="documento.name"
                    :righe="2"
                />

                <!-- Una riga sola, mai a capo: le categorie sono un nome tagliato con i puntini o il contatore (`BadgeCategorie`). -->
                <div class="mt-2.5 flex items-center justify-between gap-2" data-riga-telefono>
                    <div class="flex min-w-0 items-center gap-1.5">
                        <BadgeElenco
                            v-if="documento.mime_type"
                            tono="neutro" class="uppercase"
                        >
                            {{ documento.mime_type }}
                        </BadgeElenco>
                        <BadgeElenco
                            v-if="stato === 'da-approvare'"
                            class="border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800/50 dark:bg-amber-500/15 dark:text-amber-300"
                        >
                            Da approvare
                        </BadgeElenco>
                        <BadgeElenco
                            v-else-if="stato === 'pubblicato'"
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
                        <BadgeCategorie :categorie="documento.categorie" :sottotitolo="documento.name" />
                    </div>

                    <button
                        v-if="striscia.length > 0"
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

            <!-- Cassetto mobile aperto, come nelle card di comunicazioni e segnalazioni -->
            <div
                v-if="cassettoMobileAperto && striscia.length > 0"
                data-striscia-mobile
                data-cassetto-mobile-contenuto
                class="rounded-b-xl border-t border-border/60 bg-slate-50/70 px-3.5 py-3 text-xs text-muted-foreground dark:bg-zinc-900/50"
            >
                <dl class="space-y-1.5">
                    <div v-for="voce in striscia" :key="voce.chiave" class="flex items-center justify-between gap-3" :data-striscia-voce="voce.chiave">
                        <dt class="shrink-0 text-muted-foreground">{{ voce.etichetta }}</dt>
                        <dd v-if="voce.badge" class="min-w-0 text-right"><BadgeCondomini :nomi="voce.badge" titolo="Condomini del documento" :sottotitolo="documento.name" /></dd>
                        <dd v-else class="min-w-0 text-right break-words">
                            <strong class="font-medium text-foreground/90" :class="voce.cifre ? 'tabular-nums' : ''">{{ voce.valore }}</strong>
                            <template v-if="voce.autore">
                                da <strong class="font-medium text-foreground/90">{{ voce.autore }}</strong>
                            </template>
                        </dd>
                    </div>
                </dl>
            </div>
        </div>
    </article>
</template>
