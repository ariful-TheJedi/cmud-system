import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import babel from '@rolldown/plugin-babel';
import tailwindcss from '@tailwindcss/vite';
import react, { reactCompilerPreset } from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig, lazyPlugins, loadEnv } from 'vite-plus';
import type { Plugin } from 'vite';

/** Replace Laravel Vite's development landing template with a real root 404. */
function devServerNotFoundPage(appOrigin: string): Plugin {
    return {
        name: 'cmud-dev-server-not-found-page',
        configureServer(server) {
            server.middlewares.use((request, response, next) => {
                const pathname = new URL(request.url ?? '/', 'http://vite.local').pathname;
                if (pathname !== '/' && pathname !== '/index.html') {
                    next();
                    return;
                }

                response.statusCode = 404;
                response.setHeader('Content-Type', 'text/html; charset=utf-8');
                response.setHeader('Cache-Control', 'no-store');
                response.end(`<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#f7f9fc">
  <title>Page not found | CMUD</title>
  <style>
    * { box-sizing: border-box; }
    body { min-height: 100vh; margin: 0; display: grid; place-items: center; padding: 24px; color: #1b365d; background: #f7f9fc; font-family: "Instrument Sans", ui-sans-serif, system-ui, sans-serif; }
    main { width: min(100%, 420px); text-align: center; }
    .code { margin: 0; color: #94a3b8; font-size: 64px; font-weight: 600; letter-spacing: -.06em; line-height: 1; }
    h1 { margin: 18px 0 0; font-size: 24px; font-weight: 600; }
    p { margin: 8px 0 0; color: #64748b; font-size: 14px; line-height: 1.6; }
    a { min-height: 38px; display: inline-flex; align-items: center; justify-content: center; margin-top: 24px; padding: 0 15px; border-radius: 7px; color: #fff; background: #1b365d; font-size: 14px; font-weight: 600; text-decoration: none; }
    a:hover { background: #254878; }
    a:focus-visible { outline: 2px solid #008295; outline-offset: 3px; }
    @media (prefers-color-scheme: dark) {
      body { color: #f1f5f9; background: #171b22; }
      .code { color: #64748b; }
      p { color: #a1aab8; }
      a { color: #10283f; background: #7bd1d5; }
      a:hover { background: #9be0e3; }
    }
  </style>
</head>
<body>
  <main>
    <p class="code">404</p>
    <h1>Page not found</h1>
    <p>The page you’re looking for doesn’t exist.</p>
    <a href="${appOrigin}/login">Go to sign in</a>
  </main>
</body>
</html>`);
            });
        },
    };
}

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), '');
    const appOrigin = env.APP_URL
        ? new URL(env.APP_URL).origin
        : 'http://localhost:9000';
    const viteOrigin = env.VITE_DEV_SERVER_URL?.replace(/\/$/, '');

    return {
        plugins: lazyPlugins(() => [
            devServerNotFoundPage(appOrigin),
            laravel({
                input: ['resources/css/app.css', 'resources/js/app.tsx'],
                refresh: true,
                fonts: [
                    bunny('Instrument Sans', {
                        weights: [400, 500, 600],
                    }),
                ],
            }),
            inertia(),
            react(),
            babel({
                presets: [reactCompilerPreset()],
            }),
            tailwindcss(),
            wayfinder({
                formVariants: true,
            }),
        ]),
        server: {
            host: '0.0.0.0',
            port: Number(env.VITE_PORT || 9001),
            ...(viteOrigin ? { origin: viteOrigin } : {}),
            cors: {
                origin: [appOrigin],
            },
            strictPort: true,
            watch: {
                ignored: [
                    '**/.agents/**',
                    '**/.claude/**',
                    '**/.cursor/**',
                    '**/.junie/**',
                    '**/vendor/**',
                ],
            },
        },
        lint: {
            ignorePatterns: [
                'vendor/**',
                'node_modules/**',
                'public/**',
                'bootstrap/ssr/**',
                'tailwind.config.js',
                'resources/js/actions/**',
                'resources/js/components/ui/*',
                'resources/js/routes/**',
                'resources/js/wayfinder/**',
            ],
            options: {
                denyWarnings: true,
                typeAware: true,
            },
        },
        fmt: {
            printWidth: 80,
            tabWidth: 4,
            singleQuote: true,
            semi: true,
            singleAttributePerLine: false,
            htmlWhitespaceSensitivity: 'css',
            ignorePatterns: [
                '.github/**',
                'composer.json',
                'resources/js/components/ui/*',
                'resources/views/mail/*',
            ],
            sortTailwindcss: {
                functions: ['clsx', 'cn', 'cva'],
                stylesheet: 'resources/css/app.css',
            },
        },
    };
});
