<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Un allegato nella pagina «Allegati» dello studio (decisione 940), sul modello della card dell'archivio.
 *
 * - La casella sceglie l'allegato per le azioni in blocco.
 * - Il nome apre il file in una scheda nuova; sotto, «Nella comunicazione …» o «Nella segnalazione …» la apre (niente badge
 *   del tipo, decisione 1002).
 * - Lo stato: «Da approvare» o «Pubblicato». «Approva» sta in vista quando si può approvare.
 * - Il menu «…»: Apri, Scarica, Apri la segnalazione o la comunicazione, Approva, Elimina, secondo ciò che il server
 *   dice di chi guarda (`puo_approvare`, `puo_eliminare`).
 * - La striscia: quando e da chi, quanto pesa, per quali condomini. Il giorno e l'ora sono quelli di Roma. Sul telefono sta in un
 *   cassetto che si apre con «Dettagli», come nelle card di comunicazioni e segnalazioni (11/12/2026).
 */
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Check, ChevronDown, CircleAlert, CircleCheck, Download, ExternalLink, FileText, Image, MessageSquareText, MoreHorizontal, Trash2 } from 'lucide-vue-next';
import BadgeCondomini from '@/components/BadgeCondomini.vue';
import BadgeElenco from '@/components/BadgeElenco.vue';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useFormat } from '@/composables/useFormat';
import { CLASSE_MENU_CARD } from '@/lib/cardElenco';
import type { AllegatoRigaPagina } from '@/types/allegati';

const props = defineProps<{
    allegato: AllegatoRigaPagina;
    scelto: boolean;
}>();

const emit = defineEmits<{
    (e: 'scegli', allegato: AllegatoRigaPagina): void;
    (e: 'approva', allegato: AllegatoRigaPagina): void;
    (e: 'elimina', allegato: AllegatoRigaPagina): void;
}>();

const { formatFileSize } = useFormat();

const estensione = computed(() => {
    const nome = props.allegato.nome;
    return nome.includes('.') ? (nome.split('.').pop() ?? 'file') : 'file';
});

const immagine = computed(() => /^(jpe?g|png|gif|webp|heic|heif)$/i.test(estensione.value));
const segnalazione = computed(() => props.allegato.tipo === 'segnalazioni');
const daApprovare = computed(() => props.allegato.stato === 'in_attesa');
const puoApprovare = computed(() => props.allegato.puo_approvare && daApprovare.value);

const giornoOra = computed(() => {
    const iso = props.allegato.caricato_il;
    if (!iso) return null;
    const data = new Date(iso);
    if (Number.isNaN(data.getTime())) return null;
    const parti = new Intl.DateTimeFormat('it-IT', {
        timeZone: 'Europe/Rome',
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    }).formatToParts(data);
    const p = (tipo: string) => parti.find((x) => x.type === tipo)?.value ?? '';
    return { giorno: `${p('day')}/${p('month')}/${p('year')}`, ora: `${p('hour')}:${p('minute')}` };
});

const dimensione = computed(() => (props.allegato.dimensione > 0 ? formatFileSize(props.allegato.dimensione) : null));
const condomini = computed(() => props.allegato.condomini.filter(Boolean));
// «Nella comunicazione …» o «Nella segnalazione …» al posto del badge del tipo (decisione 1002).
const dove = computed(() => (segnalazione.value ? 'Nella segnalazione' : 'Nella comunicazione'));

/** Sul telefono la striscia è chiusa: si apre con «Dettagli» sotto la card. */
const cassettoMobileAperto = ref(false);
</script>

<template>
    <article
        :data-allegato-card="allegato.id"
        :data-stato="allegato.stato"
        class="rounded-xl border bg-card shadow-2xs transition-colors"
        :class="scelto ? 'border-foreground/40' : 'border-border'"
    >
        <!-- DESKTOP (md+) -->
        <div class="hidden md:block">
            <div class="flex items-center gap-4 rounded-t-xl px-5 py-3.5 transition-colors hover:bg-muted/35">
                <button
                    type="button"
                    data-scegli
                    :aria-pressed="scelto ? 'true' : 'false'"
                    :aria-label="`Seleziona ${allegato.nome}`"
                    class="inline-flex size-4 shrink-0 cursor-pointer items-center justify-center rounded border"
                    :class="scelto ? 'border-foreground bg-foreground text-background' : 'border-border bg-card'"
                    @click="emit('scegli', allegato)"
                >
                    <Check v-if="scelto" class="size-3" aria-hidden="true" />
                </button>
                <div class="flex size-11 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-foreground" aria-hidden="true">
                    <Image v-if="immagine" class="size-[18px]" />
                    <FileText v-else class="size-[18px]" />
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <a
                            :href="allegato.url_apri"
                            target="_blank"
                            rel="noopener"
                            data-nome-allegato
                            class="text-sm font-semibold break-all text-foreground underline-offset-2 hover:underline"
                        >
                            {{ allegato.nome }}
                        </a>
                        <BadgeElenco tono="neutro" class="uppercase">
                            {{ estensione }}
                        </BadgeElenco>
                    </div>
                    <p class="mt-1 text-[13px] leading-snug break-words text-muted-foreground" data-dove>
                        {{ dove }}
                        <Link :href="allegato.url_elemento" data-link-elemento class="font-medium text-foreground underline-offset-2 hover:underline">
                            {{ allegato.elemento }}
                        </Link>
                    </p>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <BadgeElenco
                        v-if="daApprovare"
                        data-stato-allegato="in_attesa"
                        class="border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800/50 dark:bg-amber-500/15 dark:text-amber-300"
                    >
                        Da approvare
                    </BadgeElenco>
                    <BadgeElenco
                        v-else
                        data-stato-allegato="pubblicato"
                        tono="verde"
                    >
                        Pubblicato
                    </BadgeElenco>
                    <button
                        v-if="puoApprovare"
                        type="button"
                        data-azione-riga="approva"
                        class="inline-flex h-[30px] shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                        @click="emit('approva', allegato)"
                    >
                        <CircleCheck class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Approva</span>
                    </button>
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                data-azione="menu-allegato"
                                :class="CLASSE_MENU_CARD"
                                :aria-label="`Azioni per ${allegato.nome}`"
                            >
                                <MoreHorizontal class="size-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-[215px] rounded-[10px] border-border bg-card p-1 shadow-sm">
                            <DropdownMenuItem as-child class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5">
                                <a :href="allegato.url_apri" target="_blank" rel="noopener" data-azione-menu="apri" class="flex items-center gap-2">
                                    <ExternalLink class="size-3.5 shrink-0" />
                                    <span>Apri</span>
                                </a>
                            </DropdownMenuItem>
                            <DropdownMenuItem as-child class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5">
                                <a :href="allegato.url_scarica" data-azione-menu="scarica" class="flex items-center gap-2">
                                    <Download class="size-3.5 shrink-0" />
                                    <span>Scarica</span>
                                </a>
                            </DropdownMenuItem>
                            <DropdownMenuItem as-child class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5">
                                <Link :href="allegato.url_elemento" data-azione-menu="elemento" class="flex items-center gap-2">
                                    <CircleAlert v-if="segnalazione" class="size-3.5 shrink-0" />
                                    <MessageSquareText v-else class="size-3.5 shrink-0" />
                                    <span>{{ segnalazione ? 'Apri la segnalazione' : 'Apri la comunicazione' }}</span>
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                v-if="puoApprovare"
                                data-azione-menu="approva"
                                class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                @click="emit('approva', allegato)"
                            >
                                <CircleCheck class="size-3.5 shrink-0" />
                                <span>Approva</span>
                            </DropdownMenuItem>
                            <template v-if="allegato.puo_eliminare">
                                <DropdownMenuSeparator class="my-1" />
                                <DropdownMenuItem
                                    data-azione-menu="elimina"
                                    class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium text-destructive focus:text-destructive [&>svg]:size-3.5"
                                    @click="emit('elimina', allegato)"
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
                data-striscia-desktop
                class="flex flex-wrap items-center gap-x-2.5 gap-y-1 rounded-b-xl border-t border-border/60 bg-muted/40 px-5 py-2 text-xs text-muted-foreground dark:bg-zinc-900/50"
            >
                <template v-if="condomini.length > 0">
                    <BadgeCondomini :nomi="condomini" titolo="Condomini dell'allegato" :sottotitolo="allegato.nome" data-striscia-voce="condomini" />
                    <span v-if="giornoOra" aria-hidden="true">·</span>
                </template>
                <span v-if="giornoOra" class="inline-flex flex-wrap items-center gap-x-1.5" data-striscia-voce="caricato">
                    <span>Caricato il</span>
                    <strong class="font-medium text-foreground/90 tabular-nums">{{ giornoOra.giorno }}</strong>
                    <span>alle</span>
                    <strong class="font-medium text-foreground/90 tabular-nums">{{ giornoOra.ora }}</strong>
                    <span>da</span>
                    <strong class="font-medium text-foreground/90">{{ allegato.autore }}</strong>
                </span>
                <template v-if="dimensione">
                    <span aria-hidden="true">·</span>
                    <span class="inline-flex flex-wrap items-center gap-x-1.5" data-striscia-voce="dimensione">
                        <span>Dimensione</span>
                        <strong class="font-medium text-foreground/90 tabular-nums">{{ dimensione }}</strong>
                    </span>
                </template>
            </div>
        </div>

        <!-- MOBILE (< md) -->
        <div class="md:hidden">
            <div :class="cassettoMobileAperto ? 'rounded-t-xl' : 'rounded-xl'" class="px-3.5 py-3">
                <div class="flex items-start gap-2.5">
                    <div class="pt-2.5">
                        <button
                            type="button"
                            :aria-pressed="scelto ? 'true' : 'false'"
                            :aria-label="`Seleziona ${allegato.nome}`"
                            class="inline-flex size-4 shrink-0 cursor-pointer items-center justify-center rounded border"
                            :class="scelto ? 'border-foreground bg-foreground text-background' : 'border-border bg-card'"
                            @click="emit('scegli', allegato)"
                        >
                            <Check v-if="scelto" class="size-3" aria-hidden="true" />
                        </button>
                    </div>
                    <div class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-foreground" aria-hidden="true">
                        <Image v-if="immagine" class="size-4" />
                        <FileText v-else class="size-4" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <a
                            :href="allegato.url_apri"
                            target="_blank"
                            rel="noopener"
                            class="block text-sm leading-snug font-semibold break-all text-foreground underline-offset-2 hover:underline"
                        >
                            {{ allegato.nome }}
                        </a>
                    </div>
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button type="button" variant="outline" size="icon" class="size-8 shrink-0 cursor-pointer" :aria-label="`Azioni per ${allegato.nome}`">
                                <MoreHorizontal class="size-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-[215px] rounded-[10px] border-border bg-card p-1 shadow-sm">
                            <DropdownMenuItem as-child class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5">
                                <a :href="allegato.url_apri" target="_blank" rel="noopener" class="flex items-center gap-2">
                                    <ExternalLink class="size-3.5 shrink-0" />
                                    <span>Apri</span>
                                </a>
                            </DropdownMenuItem>
                            <DropdownMenuItem as-child class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5">
                                <a :href="allegato.url_scarica" class="flex items-center gap-2">
                                    <Download class="size-3.5 shrink-0" />
                                    <span>Scarica</span>
                                </a>
                            </DropdownMenuItem>
                            <DropdownMenuItem as-child class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5">
                                <Link :href="allegato.url_elemento" class="flex items-center gap-2">
                                    <CircleAlert v-if="segnalazione" class="size-3.5 shrink-0" />
                                    <MessageSquareText v-else class="size-3.5 shrink-0" />
                                    <span>{{ segnalazione ? 'Apri la segnalazione' : 'Apri la comunicazione' }}</span>
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                v-if="puoApprovare"
                                class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                @click="emit('approva', allegato)"
                            >
                                <CircleCheck class="size-3.5 shrink-0" />
                                <span>Approva</span>
                            </DropdownMenuItem>
                            <template v-if="allegato.puo_eliminare">
                                <DropdownMenuSeparator class="my-1" />
                                <DropdownMenuItem
                                    class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium text-destructive focus:text-destructive [&>svg]:size-3.5"
                                    @click="emit('elimina', allegato)"
                                >
                                    <Trash2 class="size-3.5 shrink-0" />
                                    <span>Elimina</span>
                                </DropdownMenuItem>
                            </template>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
                <p class="mt-2 text-[13px] leading-snug break-words text-muted-foreground">
                    {{ dove }}
                    <Link :href="allegato.url_elemento" class="font-medium text-foreground underline-offset-2 hover:underline">{{ allegato.elemento }}</Link>
                </p>
                <div v-if="puoApprovare" class="mt-2.5">
                    <button
                        type="button"
                        class="inline-flex h-[30px] shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                        @click="emit('approva', allegato)"
                    >
                        <CircleCheck class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Approva</span>
                    </button>
                </div>
                <div class="mt-2.5 flex items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <BadgeElenco tono="neutro" class="uppercase">
                            {{ estensione }}
                        </BadgeElenco>
                        <BadgeElenco
                            v-if="daApprovare"
                            class="border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800/50 dark:bg-amber-500/15 dark:text-amber-300"
                        >
                            Da approvare
                        </BadgeElenco>
                        <BadgeElenco
                            v-else
                            tono="verde"
                        >
                            Pubblicato
                        </BadgeElenco>
                    </div>
                    <button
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
            <div v-if="cassettoMobileAperto" data-striscia-mobile data-cassetto-mobile-contenuto class="rounded-b-xl border-t border-border/60 bg-slate-50/70 px-3.5 py-3 text-xs text-muted-foreground dark:bg-zinc-900/50">
                <dl class="space-y-1.5">
                    <div v-if="condomini.length > 0" class="flex items-center justify-between gap-3" data-cassetto-voce="condomini">
                        <dt class="shrink-0">{{ condomini.length === 1 ? 'Condominio' : 'Condomini' }}</dt>
                        <dd class="min-w-0 text-right"><BadgeCondomini :nomi="condomini" titolo="Condomini dell'allegato" :sottotitolo="allegato.nome" /></dd>
                    </div>
                    <div v-if="giornoOra" class="flex items-center justify-between gap-3" data-cassetto-voce="caricato">
                        <dt class="shrink-0">Caricato il</dt>
                        <dd class="min-w-0 text-right break-words">
                            <strong class="font-medium text-foreground/90 tabular-nums">{{ giornoOra.giorno }}</strong> alle
                            <strong class="font-medium text-foreground/90 tabular-nums">{{ giornoOra.ora }}</strong> da
                            <strong class="font-medium text-foreground/90">{{ allegato.autore }}</strong>
                        </dd>
                    </div>
                    <div v-if="dimensione" class="flex items-center justify-between gap-3" data-cassetto-voce="dimensione">
                        <dt class="shrink-0">Dimensione</dt>
                        <dd class="min-w-0 text-right"><strong class="font-medium text-foreground/90 tabular-nums">{{ dimensione }}</strong></dd>
                    </div>
                </dl>
            </div>
        </div>
    </article>
</template>
