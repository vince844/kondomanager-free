<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script lang="ts">
import { ref } from 'vue';

/** La tendina aperta nella barra: una sola alla volta, anche se ogni voce ha il suo NavigationMenu. Aprirne una chiude l'altra. */
const tendinaAperta = ref('');
</script>

<script setup lang="ts">
/**
 * Una tendina del menu in alto, con l'icona e la frase di ogni voce (decisioni 1426 e 1444). Sotto c'è il NavigationMenu di reka-ui, lo stesso di
 * shadcn-vue: si apre passandoci sopra o con un clic, Invio e Spazio la aprono dalla tastiera, le frecce scorrono le voci, Esc la chiude, e la voce scelta
 * la chiude. Le voci stanno in fila su due colonne (una, se la voce è una sola), senza i titoli dei gruppi; una voce senza icona non lascia il posto vuoto
 * (decisione 1459). Una tendina per ogni voce della barra, senza il «viewport» comune: il pannello si apre verso destra, sotto la sua voce, e resta dentro
 * la finestra a 16 pixel dal bordo.
 *
 * - **`aspetto="gestionale"`** (di serie): la voce della barra del gestionale, con la freccia.
 * - **`aspetto="studio"`**: la voce della barra dello studio (`AppHeader.vue`), con l'icona, l'imbottitura delle altre voci di quella barra (`px-2`) e
 *   la stessa freccia, a 4 pixel dal nome come nel gestionale (decisione 1472): perché la riga di un amministratore stia nei 1.280 pixel con le due
 *   frecce, tutte le voci della barra hanno `px-2` invece di `px-3` (`TendinaDelMenuMisura.test.ts`).
 *
 * La frase di ogni voce sta su una riga sola (decisione 1471): `whitespace-nowrap`, e se una frase non ci sta si accorcia la frase, non la scritta
 * (`TendinaDelMenuMisura.test.ts` la misura con il carattere della pagina in tutte le lingue).
 */
import { Link } from '@inertiajs/vue3';
import { ChevronDown } from 'lucide-vue-next';
import { NavigationMenuContent, NavigationMenuItem, NavigationMenuLink, NavigationMenuList, NavigationMenuRoot, NavigationMenuTrigger } from 'reka-ui';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { buttonVariants } from '@/components/ui/button';
import { voceDellaPagina, type GruppoDellaTendina } from '@/lib/menu/tendinaDelMenu';
import { cn } from '@/lib/utils';

const props = withDefaults(
    defineProps<{
        titolo: string;
        gruppi: GruppoDellaTendina[];
        accesa: boolean;
        url: string;
        /** L'icona della voce nella barra (lo studio la mostra). */
        icona?: Component;
        aspetto?: 'gestionale' | 'studio';
        /** Se una voce della tendina contiene la pagina aperta: di serie confronta gli indirizzi (`sullaPagina`). */
        accende?: (href: string) => boolean;
    }>(),
    { icona: undefined, aspetto: 'gestionale', accende: undefined },
);

// Una tendina che sparisce (la barra si ridisegna) non resta «aperta» per le altre.
onBeforeUnmount(() => {
    if (tendinaAperta.value === props.titolo) tendinaAperta.value = '';
});

const voci = computed(() => props.gruppi.flatMap((g) => g.voci));
const vocePagina = computed(() => voceDellaPagina(voci.value, props.url, props.accende));
/** Due colonne da 256 pixel; con una voce sola, una. */
const colonne = computed(() => (voci.value.length > 1 ? 2 : 1));
const larghezza = computed(() => colonne.value * 256 + 16);

const classeVoce = computed(() =>
    props.aspetto === 'studio'
        ? cn(
              buttonVariants({ variant: 'ghost' }),
              'group h-9 px-2 flex items-center text-sm font-medium cursor-pointer data-[state=open]:bg-accent data-[state=open]:text-accent-foreground',
              props.accesa ? 'bg-accent text-accent-foreground' : 'hover:bg-accent',
          )
        : cn(
              'group inline-flex shrink-0 cursor-pointer items-center gap-1 whitespace-nowrap rounded-md px-2.5 py-1.5 text-[13px] font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring/40 data-[state=open]:bg-muted data-[state=open]:text-foreground',
              props.accesa ? 'bg-muted text-foreground' : 'text-muted-foreground hover:text-foreground',
          ),
);

/**
 * Il pannello si apre sotto l'inizio della voce, verso destra, ma resta dentro la finestra, a 16 pixel dai bordi: se a destra non ci sta, si sposta a
 * sinistra quanto basta.
 */
const voce = ref<{ $el: HTMLElement } | null>(null);
const sinistra = ref(0);
function colloca() {
    const r = voce.value?.$el?.getBoundingClientRect?.();
    if (!r) return;
    const margine = 16;
    let x = 0;
    const fuori = r.left + larghezza.value - (window.innerWidth - margine);
    if (fuori > 0) x -= fuori;
    if (r.left + x < margine) x = margine - r.left;
    sinistra.value = Math.round(x);
}
watch(() => tendinaAperta.value === props.titolo, (aperta) => aperta && colloca());
</script>

<template>
    <NavigationMenuRoot
        as="div"
        :model-value="tendinaAperta === titolo ? titolo : ''"
        @update:model-value="(v: string) => (tendinaAperta = v ? v : tendinaAperta === titolo ? '' : tendinaAperta)"
        :delay-duration="90"
        :skip-delay-duration="200"
        class="relative"
        :data-tendina="titolo"
    >
        <NavigationMenuList class="flex">
            <NavigationMenuItem ref="voce" :value="titolo" class="relative">
                <NavigationMenuTrigger :class="classeVoce">
                    <component :is="icona" v-if="icona" class="h-4 w-4" aria-hidden="true" />
                    {{ titolo }}
                    <ChevronDown
                        class="size-3.5 opacity-60 transition-transform duration-200 group-data-[state=open]:rotate-180"
                        :class="aspetto === 'studio' ? '-ml-1' : ''"
                        aria-hidden="true"
                        data-freccia-tendina
                    />
                </NavigationMenuTrigger>

                <NavigationMenuContent
                    class="absolute top-full z-50 mt-2 origin-top-left rounded-xl border border-border bg-popover p-2 text-popover-foreground shadow-lg outline-none data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=closed]:zoom-out-95"
                    :style="{ width: `${larghezza}px`, left: `${sinistra}px` }"
                >
                    <ul class="grid gap-x-1" :class="colonne === 2 ? 'grid-cols-2' : 'grid-cols-1'">
                        <li v-for="v in voci" :key="v.titolo">
                            <NavigationMenuLink as-child :active="v.href === vocePagina">
                                <Link
                                    :href="v.href"
                                    class="flex items-start gap-3 rounded-lg px-2.5 py-2 outline-none transition-colors hover:bg-muted focus-visible:bg-muted data-[active]:bg-muted"
                                    :data-voce-tendina="v.titolo"
                                >
                                    <component :is="v.icona" v-if="v.icona" class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span class="min-w-0">
                                        <span class="block text-[13px] leading-5 font-medium text-foreground">{{ v.titolo }}</span>
                                        <span v-if="v.frase" class="block whitespace-nowrap text-xs leading-snug text-muted-foreground" data-frase-tendina>{{ v.frase }}</span>
                                    </span>
                                </Link>
                            </NavigationMenuLink>
                        </li>
                    </ul>
                </NavigationMenuContent>
            </NavigationMenuItem>
        </NavigationMenuList>
    </NavigationMenuRoot>
</template>
