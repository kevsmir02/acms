<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#0a301b">
        <title>@yield('title') - {{ config('app.name', 'ACMS') }}</title>
        <style>
            :root {
                color-scheme: light;
                --bg: oklch(0.983 0.005 120);
                --card: oklch(1 0 0);
                --fg: oklch(0.205 0.018 160);
                --muted-fg: oklch(0.47 0.016 155);
                --border: oklch(0.905 0.009 145);
                --border-strong: oklch(0.83 0.013 150);
                --sunken: oklch(0.963 0.006 135);
                --primary: oklch(0.405 0.098 150);
                --primary-hover: oklch(0.34 0.08 152);
                --primary-fg: oklch(1 0 0);
                --rail: oklch(0.275 0.058 155);
                --ring: oklch(0.55 0.17 245);
                --status-neutral-bg: oklch(0.955 0.006 150);
                --status-neutral-border: oklch(0.87 0.01 150);
                --status-neutral-text: oklch(0.4 0.016 155);
                --status-warning-bg: oklch(0.968 0.045 88);
                --status-warning-border: oklch(0.83 0.105 80);
                --status-warning-text: oklch(0.43 0.09 62);
                --status-danger-bg: oklch(0.962 0.028 22);
                --status-danger-border: oklch(0.84 0.075 22);
                --status-danger-text: oklch(0.46 0.165 27);
            }

            *, *::before, *::after {
                box-sizing: border-box;
            }

            body {
                margin: 0;
                min-height: 100svh;
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                padding: 2.5rem 1rem;
                background: var(--bg);
                color: var(--fg);
                font-family: 'Inter', ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif;
                -webkit-font-smoothing: antialiased;
                line-height: 1.5;
            }

            .shell {
                width: 100%;
                max-width: 28rem;
                display: flex;
                flex-direction: column;
                gap: 1.5rem;
            }

            .brand {
                display: flex;
                flex-direction: column;
                align-items: center;
                text-align: center;
                gap: 0.75rem;
            }

            .brand-seal {
                width: 3.5rem;
                height: 3.5rem;
                object-fit: contain;
            }

            .brand-title {
                margin: 0;
                font-family: 'Source Serif 4', Georgia, 'Times New Roman', serif;
                font-size: 1.125rem;
                font-weight: 600;
                line-height: 1.3;
                color: var(--rail);
                letter-spacing: -0.01em;
            }

            .brand-subtitle {
                margin: 0.125rem 0 0;
                font-size: 0.8125rem;
                color: var(--muted-fg);
            }

            .card {
                background: var(--card);
                border: 1px solid var(--border);
                border-radius: 0.625rem;
                box-shadow: 0 1px 0 oklch(0.205 0.018 160 / 0.04);
                padding: 1.5rem;
                display: flex;
                flex-direction: column;
                gap: 1.25rem;
            }

            .badge {
                display: inline-flex;
                align-items: center;
                gap: 0.375rem;
                width: fit-content;
                padding: 0.1875rem 0.625rem;
                border-radius: 0.25rem;
                border: 1px solid var(--status-neutral-border);
                background: var(--status-neutral-bg);
                color: var(--status-neutral-text);
                font-size: 0.75rem;
                font-weight: 600;
                line-height: 1.4;
            }

            .badge-warning {
                border-color: var(--status-warning-border);
                background: var(--status-warning-bg);
                color: var(--status-warning-text);
            }

            .badge-danger {
                border-color: var(--status-danger-border);
                background: var(--status-danger-bg);
                color: var(--status-danger-text);
            }

            .heading {
                margin: 0.75rem 0 0;
                font-family: 'Source Serif 4', Georgia, 'Times New Roman', serif;
                font-size: 1.5rem;
                font-weight: 600;
                line-height: 1.25;
                letter-spacing: -0.015em;
                color: var(--fg);
            }

            .message {
                margin: 0.5rem 0 0;
                font-size: 0.875rem;
                color: var(--muted-fg);
            }

            .actions {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 0.75rem;
                padding-top: 0.25rem;
            }

            .btn {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                min-height: 2.75rem;
                padding: 0 1rem;
                border-radius: 0.375rem;
                font-size: 0.875rem;
                font-weight: 500;
                text-decoration: none;
                cursor: pointer;
                transition: background-color 120ms ease, border-color 120ms ease;
            }

            @media (min-width: 640px) {
                .btn {
                    min-height: 2.25rem;
                }
            }

            .btn:focus-visible {
                outline: 2px solid var(--ring);
                outline-offset: 2px;
            }

            .btn-primary {
                background: var(--primary);
                color: var(--primary-fg);
                border: 1px solid transparent;
            }

            .btn-primary:hover {
                background: var(--primary-hover);
            }

            .btn-outline {
                background: var(--card);
                color: var(--fg);
                border: 1px solid var(--border-strong);
            }

            .btn-outline:hover {
                background: var(--sunken);
            }

            .footer {
                text-align: center;
                font-size: 0.75rem;
                color: var(--muted-fg);
            }

            @media (prefers-reduced-motion: reduce) {
                *, *::before, *::after {
                    animation-duration: 0.01ms !important;
                    transition-duration: 0.01ms !important;
                }
            }
        </style>
    </head>
    <body>
        <main class="shell">
            <header class="brand">
                <img
                    src="{{ asset('images/brand/acms-seal.png') }}"
                    alt="Angeles City Medical Society seal"
                    width="56"
                    height="56"
                    class="brand-seal"
                >
                <div>
                    <p class="brand-title" translate="no">Angeles City Medical Society</p>
                    <p class="brand-subtitle">Est. 1972 · Pampanga</p>
                </div>
            </header>

            <section class="card" aria-labelledby="error-heading">
                <div>
                    <span class="badge @yield('badge_class')" translate="no">HTTP @yield('code') · @yield('badge_label')</span>
                    <h1 id="error-heading" class="heading">@yield('heading')</h1>
                    <p class="message">@yield('message')</p>
                </div>

                <div class="actions">
                    @yield('actions')
                </div>
            </section>

            <footer class="footer">
                Angeles City Medical Society · ACMS
            </footer>
        </main>
    </body>
</html>
