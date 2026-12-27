import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { PDFDocumentLoadingTask, PDFDocumentProxy } from 'pdfjs-dist';
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';

type Props = {
    template: { id: number; name: string; version_number: number };
    pdfUrl: string;
    downloadUrl: string;
    backUrl: string;
};

const buttonClass =
    'rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium hover:bg-gray-50 disabled:opacity-50';

function isBlankPage(canvas: HTMLCanvasElement): boolean {
    const context = canvas.getContext('2d');
    if (!context) return false;
    const pixels = context.getImageData(0, 0, canvas.width, canvas.height).data;
    for (let index = 0; index < pixels.length; index += 4) {
        if (
            pixels[index + 3] > 0 &&
            (pixels[index] < 245 ||
                pixels[index + 1] < 245 ||
                pixels[index + 2] < 245)
        )
            return false;
    }
    return true;
}

/** Draw PDF pages locally so viewing does not depend on a browser PDF plug-in. */
export default function CertificatePreview({
    template,
    pdfUrl,
    downloadUrl,
    backUrl,
}: Props) {
    const canvasRef = useRef<HTMLCanvasElement>(null);
    const [pdfDocument, setPdfDocument] = useState<PDFDocumentProxy | null>(
        null,
    );
    const [pageNumber, setPageNumber] = useState(1);
    const [renderedPage, setRenderedPage] = useState(0);
    const [blankPage, setBlankPage] = useState<number | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        const abort = new AbortController();
        let disposed = false;
        let loadingTask: PDFDocumentLoadingTask | undefined;
        const load = async () => {
            try {
                const pdfjs = await import('pdfjs-dist');
                pdfjs.GlobalWorkerOptions.workerSrc = workerUrl;
                const response = await fetch(pdfUrl, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/pdf' },
                    signal: abort.signal,
                });
                if (
                    !response.ok ||
                    !response.headers
                        .get('content-type')
                        ?.includes('application/pdf')
                ) {
                    throw new Error('The preview could not be loaded.');
                }
                const data = new Uint8Array(await response.arrayBuffer());
                if (disposed) return;
                loadingTask = pdfjs.getDocument({
                    data,
                    useSystemFonts: true,
                });
                const document = await loadingTask.promise;
                if (!disposed) setPdfDocument(document);
            } catch {
                if (!disposed)
                    setError(
                        'The preview could not be displayed. Try again, or download the original DOCX.',
                    );
            }
        };
        void load();
        return () => {
            disposed = true;
            abort.abort();
            void loadingTask?.destroy();
        };
    }, [pdfUrl, attempt]);

    useEffect(() => {
        if (!pdfDocument) return;
        let disposed = false;
        let cancelRender: (() => void) | undefined;
        const render = async () => {
            try {
                const page = await pdfDocument.getPage(pageNumber);
                const canvas = canvasRef.current;
                if (disposed || !canvas) return;
                const viewport = page.getViewport({
                    scale: 1.5 * Math.min(window.devicePixelRatio || 1, 2),
                });
                canvas.width = Math.ceil(viewport.width);
                canvas.height = Math.ceil(viewport.height);
                const task = page.render({ canvas, viewport });
                cancelRender = () => task.cancel();
                await task.promise;
                if (!disposed) {
                    setBlankPage(isBlankPage(canvas) ? pageNumber : null);
                    setRenderedPage(pageNumber);
                }
            } catch {
                if (!disposed)
                    setError(
                        'This page could not be displayed. Try again, or download the original DOCX.',
                    );
            }
        };
        void render();
        return () => {
            disposed = true;
            cancelRender?.();
        };
    }, [pdfDocument, pageNumber]);

    const ready = pdfDocument !== null && renderedPage === pageNumber;
    const retry = () => {
        setError(null);
        setPdfDocument(null);
        setPageNumber(1);
        setRenderedPage(0);
        setBlankPage(null);
        setAttempt((value) => value + 1);
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Certificate templates', href: backUrl },
                { title: 'Preview', href: '#' },
            ]}
        >
            <Head title={`Preview: ${template.name}`} />
            <main className="min-h-screen space-y-4 bg-gray-100 p-4 text-gray-900 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-4 rounded-xl border bg-white p-4">
                    <div>
                        <h1 className="text-xl font-semibold">
                            {template.name}
                        </h1>
                        <p className="mt-1 text-sm text-gray-600">
                            Template preview · Version {template.version_number}
                            . Placeholder tokens are shown as uploaded.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Link className={buttonClass} href={backUrl}>
                            Back to templates
                        </Link>
                        <a className={buttonClass} href={downloadUrl}>
                            Download DOCX
                        </a>
                    </div>
                </header>
                <div
                    className="flex items-center justify-center gap-4"
                    aria-label="Preview pages"
                >
                    <button
                        className={buttonClass}
                        disabled={!pdfDocument || pageNumber <= 1}
                        onClick={() => setPageNumber((value) => value - 1)}
                    >
                        Previous page
                    </button>
                    <span className="text-sm">
                        {pdfDocument
                            ? `Page ${pageNumber} of ${pdfDocument.numPages}`
                            : 'Preparing preview…'}
                    </span>
                    <button
                        className={buttonClass}
                        disabled={
                            !pdfDocument || pageNumber >= pdfDocument.numPages
                        }
                        onClick={() => setPageNumber((value) => value + 1)}
                    >
                        Next page
                    </button>
                </div>
                {error ? (
                    <div
                        role="alert"
                        className="mx-auto max-w-3xl rounded-xl border border-red-200 bg-white p-6 text-center"
                    >
                        <p className="mb-4 text-red-800">{error}</p>
                        <button className={buttonClass} onClick={retry}>
                            Try again
                        </button>
                    </div>
                ) : (
                    !ready && (
                        <div
                            role="status"
                            className="mx-auto flex min-h-64 max-w-4xl items-center justify-center gap-3 rounded-xl border bg-white p-8"
                        >
                            <span className="size-5 animate-spin rounded-full border-2 border-teal-700 border-t-transparent" />
                            Preparing your template preview…
                        </div>
                    )
                )}
                {ready && !error && blankPage === pageNumber && (
                    <p
                        role="status"
                        className="mx-auto max-w-4xl rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900"
                    >
                        This page is blank in the template preview.
                    </p>
                )}
                <div
                    className="mx-auto max-w-4xl overflow-hidden rounded border bg-white shadow-sm"
                    style={{ display: ready && !error ? 'block' : 'none' }}
                >
                    <canvas
                        ref={canvasRef}
                        aria-label={`Template preview page ${pageNumber}`}
                        className="block h-auto w-full"
                    />
                </div>
            </main>
        </AppLayout>
    );
}
