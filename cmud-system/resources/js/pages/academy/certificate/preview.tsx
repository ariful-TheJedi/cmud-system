import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { renderAsync } from 'docx-preview';

type Props = {
    template: { id: number; name: string; version_number: number };
    docxUrl: string;
    templateMime: string;
    downloadUrl: string;
    backUrl: string;
};

const buttonClass =
    'rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium hover:bg-gray-50 disabled:opacity-50';

/** Render the uploaded Word document in the browser without a server office install. */
export default function CertificatePreview({
    template,
    docxUrl,
    templateMime,
    downloadUrl,
    backUrl,
}: Props) {
    const previewRef = useRef<HTMLDivElement>(null);
    const [ready, setReady] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        const abort = new AbortController();
        let disposed = false;
        const load = async () => {
            try {
                if (templateMime === 'application/pdf') { setReady(true); return; }
                const response = await fetch(docxUrl, {
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    },
                    signal: abort.signal,
                });
                if (
                    !response.ok ||
                    !response.headers
                        .get('content-type')
                        ?.includes('application/vnd.openxmlformats-officedocument.wordprocessingml.document')
                ) {
                    throw new Error('The preview could not be loaded.');
                }
                const data = new Uint8Array(await response.arrayBuffer());
                const container = previewRef.current;
                if (disposed || !container) return;
                container.replaceChildren();
                await renderAsync(data, container, container, {
                    breakPages: true,
                    ignoreLastRenderedPageBreak: true,
                });
                if (!disposed) setReady(true);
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
        };
    }, [docxUrl, templateMime, attempt]);

    const retry = () => {
        setError(null);
        setReady(false);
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
                            Download template
                        </a>
                    </div>
                </header>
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
                {templateMime === 'application/pdf' ? <iframe title="PDF template preview" src={docxUrl} className="h-[80vh] w-full rounded border bg-white" /> : <div
                    ref={previewRef}
                    className="mx-auto max-w-4xl overflow-x-auto rounded border bg-white p-4 shadow-sm [&_.docx-wrapper]:bg-white [&_.docx-wrapper]:p-0 [&_.docx]:mx-auto"
                    style={{ display: ready && !error ? 'block' : 'none' }}
                />}
            </main>
        </AppLayout>
    );
}
