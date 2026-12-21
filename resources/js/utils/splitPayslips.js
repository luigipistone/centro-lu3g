export async function splitPayslips(files, rows) {
    const { PDFDocument } = await import('pdf-lib');
    const result = [];
    for (const [index, file] of files.entries()) {
        const pages = rows[index].split_pages;
        if (!pages) {
            result.push(file);
            continue;
        }
        const source = await PDFDocument.load(await file.arrayBuffer());
        if (pages !== source.getPageCount()) throw new Error('Numero di pagine non verificabile.');
        for (let i = 0; i < pages; i++) {
            const output = await PDFDocument.create();
            const [page] = await output.copyPages(source, [i]);
            output.addPage(page);
            const bytes = await output.save({ useObjectStreams: false });
            result.push(new File([bytes], file.name.replace(/\.pdf$/i, '') + '-pag-' + (i + 1) + '.pdf', { type: 'application/pdf' }));
        }
    }
    return result;
}
