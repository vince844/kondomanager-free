<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La card di un invito nell'elenco (decisioni 949, 950, 994 e 997), sul modello di `CardFornitoreStudio`.
 *
 * - In alto: la casella della selezione, la busta e l'indirizzo; a destra il badge dello stato (Accettato verde, Scaduto
 *   rosso, Non accettato ambra) e «…», come nelle altre card (decisione 997, che riporta lo stato in alto: con la 994
 *   stava nella striscia).
 * - Nella striscia: il condominio, come nelle card di segnalazioni e comunicazioni («Via roma +5» apre il cassetto con
 *   tutti i nomi), «Inviato il …» e, secondo lo stato, «Accettato il …», «Scaduto il …» o «Scade il …».
 * - Il menu «…» ha «Rinnova» per un invito scaduto ed «Elimina», e c'è solo per chi può invitare («Crea utenti»): è il
 *   permesso che il server chiede (`InvitoController::destroy`, `RinnovoInvitoController`). Chi non lo ha vede la card
 *   senza menu e senza casella.
 *
 * Lo stato è quello di `statoInvito()`: un invito accettato resta «Accettato» anche dopo la scadenza.
 */
import { computed } from 'vue';
import { Mail, MoreHorizontal, RotateCw, Trash2 } from 'lucide-vue-next';
import BadgeCondomini from '@/components/BadgeCondomini.vue';
import BadgeElenco from '@/components/BadgeElenco.vue';
import CasellaScelta from '@/components/moderazione/CasellaScelta.vue';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { CLASSE_BADGE_CARD, CLASSE_MENU_CARD, CLASSE_RIGA_CARD, ROSSO_DELLO_STATO, TONI_BADGE } from '@/lib/cardElenco';
import { giornoDellIstante, type InvitoDellElenco } from '@/lib/inviti/elencoInviti';
import { statoInvito } from '@/lib/inviti/statoInvito';

const props = defineProps<{
    invito: InvitoDellElenco;
    /** «Crea utenti»: il menu con «Rinnova» ed «Elimina», e la casella della selezione. */
    puoEliminare?: boolean;
    /** La card è fra quelle scelte per un'azione in blocco. */
    scelto?: boolean;
    /** Il momento con cui si decide lo stato; di solito adesso. */
    adesso?: Date;
}>();

const emit = defineEmits<{
    (e: 'elimina', invito: InvitoDellElenco): void;
    (e: 'rinnova', invito: InvitoDellElenco): void;
    (e: 'scegli', invito: InvitoDellElenco): void;
}>();

const stato = computed(() => statoInvito(props.invito.accepted_at, props.invito.expires_at, props.adesso ?? new Date()));

/** Lo stato con il suo pallino, come nelle card di segnalazioni e comunicazioni. */
const BADGE = {
    accettato: { etichetta: 'Accettato', classi: TONI_BADGE.verde, pallino: 'bg-emerald-500' },
    scaduto: { etichetta: 'Scaduto', classi: ROSSO_DELLO_STATO, pallino: 'bg-red-500' },
    in_attesa: { etichetta: 'Non accettato', classi: TONI_BADGE.ambra, pallino: 'bg-amber-500' },
} as const;

const badge = computed(() => BADGE[stato.value]);

const condomini = computed(() => (props.invito.condomini ?? []).map((c) => c.nome ?? '').filter(Boolean));

const inviatoIl = computed(() => giornoDellIstante(props.invito.created_at));

/** La seconda voce della striscia: quando è stato accettato, quando è scaduto o quando scade. */
const scadenza = computed(() => {
    if (stato.value === 'accettato') return { etichetta: 'Accettato il', giorno: giornoDellIstante(props.invito.accepted_at) };
    const giorno = giornoDellIstante(props.invito.expires_at);

    return { etichetta: stato.value === 'scaduto' ? 'Scaduto il' : 'Scade il', giorno };
});
</script>

<template>
    <article
        :data-invito-card="invito.id"
        :data-stato-invito="stato"
        class="rounded-xl border bg-card shadow-2xs transition-colors"
        :class="scelto ? 'border-foreground/40' : 'border-border'"
    >
        <div :class="CLASSE_RIGA_CARD">
            <div v-if="puoEliminare" class="flex pt-2.5 md:pt-0">
                <CasellaScelta :scelto="Boolean(scelto)" :etichetta="invito.email" @scegli="emit('scegli', invito)" />
            </div>
            <div
                class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-foreground md:size-11"
                aria-hidden="true"
            >
                <Mail class="size-4 text-muted-foreground" />
            </div>

            <!-- Alto come la busta: un indirizzo su una riga sola sta al centro, accanto a lei. -->
            <div class="flex min-h-9 min-w-0 flex-1 items-center">
                <span data-email-invito class="block min-w-0 text-sm font-semibold break-words text-foreground">{{ invito.email }}</span>
            </div>

            <div :class="CLASSE_BADGE_CARD">
                <BadgeElenco data-badge-stato :class="badge.classi">
                    <span class="size-1.5 shrink-0 rounded-full" :class="badge.pallino" aria-hidden="true" />
                    <span>{{ badge.etichetta }}</span>
                </BadgeElenco>
            </div>

            <div v-if="puoEliminare" class="shrink-0">
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            data-azione="menu-invito"
                            :class="CLASSE_MENU_CARD"
                            :aria-label="`Azioni per l'invito a ${invito.email}`"
                        >
                            <MoreHorizontal class="size-4" aria-hidden="true" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-[185px] rounded-[10px] border-border bg-card p-1 shadow-sm">
                        <DropdownMenuItem
                            v-if="stato === 'scaduto'"
                            data-azione-menu="rinnova"
                            class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                            @click="emit('rinnova', invito)"
                        >
                            <RotateCw class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Rinnova</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            data-azione-menu="elimina"
                            class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium text-destructive focus:text-destructive [&>svg]:size-3.5"
                            @click="emit('elimina', invito)"
                        >
                            <Trash2 class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Elimina</span>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </div>

        <div
            data-striscia-invito
            class="flex flex-wrap items-center gap-x-2.5 gap-y-1 rounded-b-xl border-t border-border/60 bg-slate-50/70 px-3.5 py-2 text-xs text-muted-foreground md:px-5 dark:bg-zinc-900/50"
        >
            <span data-condomini-invito class="inline-flex max-w-full min-w-0 items-center">
                <BadgeCondomini v-if="condomini.length > 0" :nomi="condomini" titolo="Condomini dell’invito" :sottotitolo="invito.email" />
                <span v-else class="italic">Nessun condominio</span>
            </span>
            <!-- Sul telefono le voci vanno a capo: senza i puntini, che resterebbero da soli in fondo alla riga. -->
            <span v-if="inviatoIl" aria-hidden="true" class="max-sm:hidden">·</span>
            <span v-if="inviatoIl" class="inline-flex items-center gap-1.5">
                <span>Inviato il</span>
                <strong class="font-medium text-foreground/90 tabular-nums">{{ inviatoIl }}</strong>
            </span>
            <span v-if="scadenza.giorno" aria-hidden="true" class="max-sm:hidden">·</span>
            <span v-if="scadenza.giorno" class="inline-flex items-center gap-1.5">
                <span>{{ scadenza.etichetta }}</span>
                <strong class="font-medium text-foreground/90 tabular-nums">{{ scadenza.giorno }}</strong>
            </span>
        </div>
    </article>
</template>
