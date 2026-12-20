// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La riga sotto il nome di un file scelto (decisione 1461 (4)): «PDF · 245 KB», «PNG · 1,2 MB». Il tipo viene dall'estensione del nome,
 * la dimensione è all'italiana, con la virgola. Serve ai riquadri dei file scelti (`components/file/FileScelto.vue`).
 */

type FileDescritto = Pick<File, 'name' | 'type' | 'size'>;

const FOTO = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
const FOGLI = ['xls', 'xlsx', 'csv', 'ods'];

/** L'estensione del nome, minuscola, senza il punto: «Preventivo.PDF» → «pdf». Senza estensione, la parte dopo «/» del tipo. */
export function estensioneDelFile(file: Pick<File, 'name' | 'type'>): string {
    const punto = file.name.lastIndexOf('.');
    if (punto > 0 && punto < file.name.length - 1) return file.name.slice(punto + 1).toLowerCase();

    return (file.type.split('/')[1] ?? '').toLowerCase();
}

/** Il tipo come si legge nella riga: «PDF», «PNG»; «FILE» quando non c'è niente da dire. */
export function tipoDelFile(file: Pick<File, 'name' | 'type'>): string {
    return estensioneDelFile(file).toUpperCase() || 'FILE';
}

const intero = new Intl.NumberFormat('it-IT', { maximumFractionDigits: 0 });
const unaCifra = new Intl.NumberFormat('it-IT', { maximumFractionDigits: 1 });

/** La dimensione all'italiana: «512 B», «8,4 KB», «245 KB», «1,2 MB», «150 MB». Una cifra dopo la virgola solo sotto il 10 per i KB e sotto il 100 per i MB. */
export function dimensioneDelFile(byte: number): string {
    if (!Number.isFinite(byte) || byte < 0) return '';
    if (byte < 1024) return `${intero.format(byte)} B`;
    const kb = byte / 1024;
    if (kb < 1024) return `${(kb < 10 ? unaCifra : intero).format(kb)} KB`;
    const mb = kb / 1024;

    return `${(mb < 100 ? unaCifra : intero).format(mb)} MB`;
}

/** «PDF · 245 KB». */
export function descrizioneDelFile(file: FileDescritto): string {
    return `${tipoDelFile(file)} · ${dimensioneDelFile(file.size)}`;
}

/** Una foto che il browser sa mostrare in miniatura. */
export function eUnaFoto(file: Pick<File, 'name' | 'type'>): boolean {
    return /^image\/(jpeg|png|webp|gif)$/i.test(file.type) || FOTO.includes(estensioneDelFile(file));
}

/** Un foglio di calcolo, per l'icona. */
export function eUnFoglio(file: Pick<File, 'name' | 'type'>): boolean {
    return FOGLI.includes(estensioneDelFile(file));
}
