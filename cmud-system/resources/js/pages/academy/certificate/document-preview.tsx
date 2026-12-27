import { Head, Link, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { useApi, ApiRequestError } from '@/hooks/use-api';
import type { Auth } from '@/types';
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';

type Props = {
    document: {
        label: string;
        pdf_url: string;
        docx_url: string;
        print_url: string;
        enrollment_id: number;
        can_print: boolean;
    };
    studentName: string;
    backUrl: string;
    printMode: boolean;
};

export default function DocumentPreview({
    document: artifact,
    studentName,
    backUrl,
    printMode,
}: Props) {
    const { request } = useApi();
    const { auth } = usePage<{ auth: Auth }>().props;
    const canPrint =
        auth.user.is_active &&
        (auth.user.is_super_admin ||
            auth.permission_keys?.includes('academy.certificates.print'));
    const container = useRef<HTMLDivElement>(null);
    const [ready, setReady] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const automaticPrint = useRef(false);

    useEffect(() => {
        let cancelled = false;
        let destroy: (() => void) | undefined;
        setReady(false);
        async function render() {
            try {
                const pdfjs = await import('pdfjs-dist');
                if (cancelled) return;
                pdfjs.GlobalWorkerOptions.workerSrc = workerUrl;
                const task = pdfjs.getDocument({
                    url: artifact.pdf_url,
                    withCredentials: true,
                });
                destroy = () => {
                    void task.destroy();
                };
                const pdf = await task.promise;
                container.current?.replaceChildren();
                for (let index = 1; index <= pdf.numPages; index++) {
                    if (cancelled) return;
                    const page = await pdf.getPage(index);
                    const viewport = page.getViewport({ scale: 2 });
                    const canvas = window.document.createElement('canvas');
                    canvas.width = viewport.width;
                    canvas.height = viewport.height;
                    canvas.className = 'certificate-sheet';
                    await page.render({ canvas, viewport }).promise;
                    if (cancelled) return;
                    container.current?.appendChild(canvas);
                }
                if (!cancelled) setReady(true);
            } catch (cause) {
                if (!cancelled)
                    setError(
                        cause instanceof Error
                            ? cause.message
                            : 'Unable to load PDF preview.',
                    );
            }
        }
        void render();
        return () => {
            cancelled = true;
            destroy?.();
        };
    }, [artifact.pdf_url]);

    async function print() {
        setBusy(true);
        setError('');
        try {
            await request(artifact.print_url, { method: 'post' });
            const channel = new BroadcastChannel('certificate-lifecycle');
            channel.postMessage({
                type: 'certificate-printed',
                enrollment: artifact.enrollment_id,
            });
            channel.close();
            window.print();
        } catch (cause) {
            setError(
                cause instanceof ApiRequestError
                    ? Object.values(cause.errors ?? {})
                          .flat()
                          .join(' ') || cause.message
                    : 'Unable to authorize printing.',
            );
        } finally {
            setBusy(false);
        }
    }

    useEffect(() => {
        if (
            ready &&
            printMode &&
            canPrint &&
            artifact.can_print &&
            !automaticPrint.current
        ) {
            automaticPrint.current = true;
            void print();
        }
        // Run automatic printing once after all pages have rendered.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [ready, printMode, canPrint, artifact.can_print]);

    return (
        <>
            <Head title={`${artifact.label} · ${studentName}`} />
            <style>{`
            body { background: #f1f5f9; }
            .certificate-sheet { display: block; width: 100%; height: auto; margin: 0 auto 24px; background: white; }
            @media print {
                @page { margin: 0; }
                body { background: white; }
                .certificate-toolbar { display: none !important; }
                .certificate-pages { max-width: none !important; padding: 0 !important; }
                .certificate-sheet { margin: 0; break-after: page; break-inside: avoid; }
                .certificate-sheet:last-child { break-after: auto; }
            }
        `}</style>
            <header className="certificate-toolbar mx-auto flex max-w-5xl flex-wrap items-center gap-4 p-5">
                <Link href={backUrl} className="text-sm underline">
                    Back to certificates
                </Link>
                <h1 className="mr-auto font-semibold">
                    {artifact.label} · {studentName}
                </h1>
                <a href={artifact.pdf_url} className="text-sm underline">
                    Download PDF
                </a>
                <a href={artifact.docx_url} className="text-sm underline">
                    Download DOCX
                </a>
                {canPrint && (
                    <button
                        type="button"
                        disabled={!ready || busy || !artifact.can_print}
                        onClick={() => void print()}
                        className="rounded-lg bg-[#17375C] px-4 py-2 text-white disabled:opacity-50"
                    >
                        {busy ? 'Preparing…' : 'Print certificate'}
                    </button>
                )}
                {!ready && !error && (
                    <p role="status" className="w-full text-sm">
                        Loading document…
                    </p>
                )}
                {!artifact.can_print && (
                    <p className="w-full text-sm text-slate-600">
                        Issue this certificate type, then generate a fresh
                        preview before printing.
                    </p>
                )}
                {error && (
                    <p role="alert" className="w-full text-sm text-red-700">
                        {error}
                    </p>
                )}
            </header>
            <div
                ref={container}
                className="certificate-pages mx-auto max-w-5xl px-4 pb-6"
            />
        </>
    );
}
