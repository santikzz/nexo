import type { BlockNoteEditor } from '@blocknote/core';
import { createElement } from 'react';
import toast from 'react-hot-toast';

// generates a PDF from a BlockNote document entirely client-side and downloads it.
// the exporter and react-pdf are imported dynamically so they stay out of the main
// editor bundle and only load when the user actually exports.
export async function exportBlockNoteToPdf(editor: BlockNoteEditor, filename: string): Promise<void> {
    try {
        const [{ PDFExporter, pdfDefaultSchemaMappings }, { pdf, Text, Link }] = await Promise.all([
            import('@blocknote/xl-pdf-exporter'),
            import('@react-pdf/renderer'),
        ]);

        const title = filename.trim() || 'Document';
        const muted = { fontSize: 9, color: '#9ca3af' } as const;

        // link-preview is a custom block with no default pdf mapping; render it as a
        // plain hyperlink so documents containing one still export.
        const mappings = {
            ...pdfDefaultSchemaMappings,
            blockMapping: {
                ...pdfDefaultSchemaMappings.blockMapping,
                linkPreview: (block: { props: { url: string } }) =>
                    createElement(Link, { src: block.props.url, style: { fontSize: 11, color: '#2563eb' } }, block.props.url),
            },
        };

        const exporter = new PDFExporter(editor.schema, mappings as typeof pdfDefaultSchemaMappings);
        const pdfDocument = await exporter.toReactPDFDocument(editor.document, {
            header: createElement(Text, { style: muted }, title),
            footer: createElement(Text, {
                style: { ...muted, textAlign: 'center' },
                render: ({ pageNumber, totalPages }: { pageNumber: number; totalPages: number }) => `${pageNumber} / ${totalPages}`,
            }),
        });

        const blob = await pdf(pdfDocument).toBlob();
        const safeName = title.replace(/[^\w.-]+/g, '_');
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `${safeName}.pdf`;
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(link.href);
    } catch {
        toast.error(t('documents:export_error'));
    }
}
