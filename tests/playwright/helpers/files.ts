/**
 * Kleine, selbst erzeugte Anhang-Fixtures fuer die deterministische
 * Attachment-Abnahme (kein Download, kein Repo-Binary noetig).
 */

/**
 * A 1x1 red PNG — enough for the client-side compressImage() path.
 *
 * @returns {Buffer} PNG bytes
 */
export function pixelPng(): Buffer {
    const base64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAAC0lEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
    return Buffer.from(base64, 'base64');
}

/**
 * Build a minimal, single-page PDF with a correct xref table — enough for the
 * bundled pdf.js to render one (blank) page through the pdfToJpeg() path.
 * Multi-page PDFs are intentionally NOT produced (the widget rejects them).
 *
 * @returns {Buffer} PDF bytes
 */
export function minimalSinglePagePdf(): Buffer {
    const objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] /Resources << >> >>',
    ];

    let pdf = '%PDF-1.4\n';
    const offsets: number[] = [];
    objects.forEach((body, index) => {
        offsets.push(Buffer.byteLength(pdf, 'utf8'));
        pdf += `${index + 1} 0 obj\n${body}\nendobj\n`;
    });

    const xrefOffset = Buffer.byteLength(pdf, 'utf8');
    pdf += 'xref\n0 4\n';
    pdf += '0000000000 65535 f \n';
    for (const offset of offsets) {
        pdf += `${String(offset).padStart(10, '0')} 00000 n \n`;
    }
    pdf += 'trailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n' + xrefOffset + '\n%%EOF';

    return Buffer.from(pdf, 'utf8');
}
