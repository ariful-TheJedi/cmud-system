import { useEffect, useRef, useState } from 'react';
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';

/** Render authenticated certificate PDFs directly inside dialogs. */
export default function PdfPreview({
    url,
    label,
}: {
    url: string;
    label: string;
}) {
    const container = useRef<HTMLDivElement>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    useEffect(() => {
        let cancelled = false;
        let dispose: (() => void) | undefined;
        setLoading(true);
        setError('');
        container.current?.replaceChildren();
        async function render() {
            try {
                const pdfjs = await import('pdfjs-dist');
                if (cancelled) return;
                pdfjs.GlobalWorkerOptions.workerSrc = workerUrl;
                const task = pdfjs.getDocument({ url, withCredentials: true });
                dispose = () => {
                    void task.destroy();
                };
                const pdf = await task.promise;
                for (let index = 1; index <= pdf.numPages; index++) {
                    if (cancelled) return;
                    const page = await pdf.getPage(index);
                    const viewport = page.getViewport({ scale: 1.5 });
                    const canvas = document.createElement('canvas');
                    canvas.width = viewport.width;
                    canvas.height = viewport.height;
                    canvas.className = 'mb-3 h-auto w-full bg-white shadow-sm';
                    canvas.setAttribute('role', 'img');
                    canvas.setAttribute(
                        'aria-label',
                        `${label}, page ${index}`,
                    );
                    await page.render({ canvas, viewport }).promise;
                    if (cancelled) return;
                    container.current?.appendChild(canvas);
                }
            } catch (cause) {
                if (!cancelled)
                    setError(
                        cause instanceof Error
                            ? cause.message
                            : 'Unable to display the PDF.',
                    );
            } finally {
                if (!cancelled) setLoading(false);
            }
        }
        void render();
        return () => {
            cancelled = true;
            dispose?.();
        };
    }, [url, label]);
    return (
        <div className="mt-4 rounded-lg border border-slate-200 bg-slate-100 p-3">
            {loading && (
                <p role="status" className="p-4 text-sm">
                    Loading certificate preview…
                </p>
            )}
            {error && (
                <p role="alert" className="p-4 text-sm text-red-700">
                    Unable to display certificate preview: {error}
                </p>
            )}
            <div ref={container} className="max-h-[65vh] overflow-y-auto" />
        </div>
    );
}
