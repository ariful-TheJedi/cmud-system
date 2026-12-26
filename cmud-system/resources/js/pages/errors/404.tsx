import { Head, Link } from '@inertiajs/react';

export default function NotFound() {
    return (
        <main className="flex min-h-screen items-center justify-center bg-background px-6 py-12 text-foreground">
            <Head title="Page not found" />
            <section className="w-full max-w-md text-center">
                <p className="text-6xl font-semibold tracking-tight text-muted-foreground/50">404</p>
                <h1 className="mt-4 text-2xl font-semibold">Page not found</h1>
                <p className="mt-2 text-sm text-muted-foreground">
                    The page you’re looking for doesn’t exist.
                </p>
                <Link
                    href="/login"
                    className="mt-6 inline-flex rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition hover:opacity-90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                >
                    Go to sign in
                </Link>
            </section>
        </main>
    );
}
