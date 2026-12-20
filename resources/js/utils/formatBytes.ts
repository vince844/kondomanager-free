// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// utils/formatBytes.ts

/** La virgola dei decimali, all'italiana (decisione 933): «845,82 KB», mai «845.82 KB». Il valore arriva già arrotondato. */
const conLaVirgola = (valore: number): string => String(valore).replace('.', ',');

export function formatBytes(
    bytes: number, 
    precision: number = 2, 
    useSiUnits: boolean = false
): string {
    if (bytes === 0) return '0 B';
    
    const base = useSiUnits ? 1000 : 1024;
    const units = useSiUnits 
        ? ['B', 'KB', 'MB', 'GB', 'TB', 'PB', 'EB', 'ZB', 'YB']
        : ['B', 'KiB', 'MiB', 'GiB', 'TiB', 'PiB', 'EiB', 'ZiB', 'YiB'];
    
    // Calcola l'unità appropriata con limite
    const exponent = Math.floor(Math.log(bytes) / Math.log(base));
    const maxExponent = units.length - 1;
    const i = Math.min(exponent, maxExponent);
    
    // Calcola e formatta il valore
    let value = bytes / Math.pow(base, i);
    
    // Rimuove decimali non necessari
    if (precision > 0) {
        value = parseFloat(value.toFixed(precision));
        // Rimuove .00 se presente
        if (value % 1 === 0) {
            return `${value} ${units[i]}`;
        }
    } else {
        value = Math.round(value);
    }
    
    return `${conLaVirgola(value)} ${units[i]}`;
}

/**
 * Lo spazio dell'archivio (11/12/2026, chiesto da Vincenzo): sempre un decimale, anche quando è zero, perché i numeri della stessa riga
 * si leggano uguali («425,2 KB · 106,3 KB · 2,0 MB»); i byte restano interi («512 B»). Unità SI, come `formatFileSize`.
 *
 * Non cambia `formatBytes`, che scrive le dimensioni dei file in tutto il resto del programma.
 */
export function formatBytesUnDecimale(bytes: number): string {
    if (!Number.isFinite(bytes) || bytes < 1000) return `${Math.max(0, Math.round(bytes || 0))} B`;

    const unita = ['KB', 'MB', 'GB', 'TB', 'PB'];
    let valore = bytes / 1000;
    let i = 0;
    // ⚠️ 999.960 byte arrotondati a un decimale fanno «1.000,0 KB»: si passa all'unità dopo prima di arrotondare.
    while (valore >= 999.95 && i < unita.length - 1) {
        valore /= 1000;
        i++;
    }

    return `${new Intl.NumberFormat('it-IT', { minimumFractionDigits: 1, maximumFractionDigits: 1 }).format(valore)} ${unita[i]}`;
}

export function formatBytesFromString(
    bytesString: string, 
    precision: number = 2, 
    useSiUnits: boolean = false
): string {
    const bytes = parseInt(bytesString, 10) || 0;
    return formatBytes(bytes, precision, useSiUnits);
}

// Utility per formattare numeri (documenti, conteggi)
export function formatNumber(
    num: number,
    options?: Intl.NumberFormatOptions
): string {
    return new Intl.NumberFormat('it-IT', options).format(num);
}