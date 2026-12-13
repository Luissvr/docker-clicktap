import preset from '../../../../vendor/filament/support/tailwind.config.preset.js';

/** Los colores `ct-*` leen los tokens de tokens.css: cambiar un token cambia todo el panel. */
export default {
    presets: [preset],
    content: [
        './app/Filament/**/*.php',
        './resources/views/**/*.blade.php',
        './vendor/filament/**/*.blade.php',
    ],
    theme: {
        extend: {
            colors: {
                ct: {
                    ink: 'var(--ct-ink)',
                    'ink-soft': 'var(--ct-ink-soft)',
                    blue: 'var(--ct-blue)',
                    'blue-hover': 'var(--ct-blue-hover)',
                    wash: 'var(--ct-blue-wash)',
                    'blue-line': 'var(--ct-blue-line)',
                    mist: 'var(--ct-mist)',
                    celeste: 'var(--ct-celeste)',
                    paper: 'var(--ct-paper)',
                    line: 'var(--ct-line)',
                    'line-strong': 'var(--ct-line-strong)',
                    muted: 'var(--ct-muted)',
                    faint: 'var(--ct-faint)',
                    field: 'var(--ct-input-border)',
                    ok: 'var(--ct-ok)',
                    'ok-bg': 'var(--ct-ok-bg)',
                    warn: 'var(--ct-warn)',
                    'warn-bg': 'var(--ct-warn-bg)',
                    bad: 'var(--ct-bad)',
                    'bad-bg': 'var(--ct-bad-bg)',
                },
            },
        },
    },
};
