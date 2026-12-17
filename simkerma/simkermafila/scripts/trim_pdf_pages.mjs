import fs from 'node:fs/promises';
import { PDFDocument } from 'pdf-lib';

const [, , inputPath, outputPath, skipPagesArg = '2'] = process.argv;
const skipPages = Math.max(0, Number.parseInt(skipPagesArg, 10) || 2);

if (!inputPath || !outputPath) {
    console.error(JSON.stringify({ ok: false, error: 'Usage: node trim_pdf_pages.mjs <input> <output> [skipPages]' }));
    process.exit(1);
}

try {
    const rawBytes = await fs.readFile(inputPath);
    const srcDoc = await PDFDocument.load(rawBytes, { ignoreEncryption: true });
    const totalPages = srcDoc.getPageCount();

    if (totalPages <= skipPages) {
        console.log(JSON.stringify({ ok: true, original_pages: totalPages, output_pages: 0 }));
        process.exit(0);
    }

    const outDoc = await PDFDocument.create();
    const keepIndices = Array.from({ length: totalPages - skipPages }, (_, i) => i + skipPages);
    const copiedPages = await outDoc.copyPages(srcDoc, keepIndices);
    for (const page of copiedPages) {
        outDoc.addPage(page);
    }

    const outBytes = await outDoc.save();
    await fs.writeFile(outputPath, outBytes);

    console.log(JSON.stringify({
        ok: true,
        original_pages: totalPages,
        output_pages: keepIndices.length,
    }));
} catch (error) {
    console.error(JSON.stringify({ ok: false, error: error?.message || String(error) }));
    process.exit(1);
}
