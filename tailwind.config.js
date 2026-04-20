/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './app/**/*.php',
        './lang/**/*.php',
        './resources/**/*.blade.php',
        './resources/**/*.js',
    ],
    theme: {
        extend: {
            colors: {
                canvas: '#F4F7FB',
                ink: '#0F172A',
                muted: '#475569',
                accent: {
                    DEFAULT: '#1D4ED8',
                    strong: '#1E40AF',
                    soft: '#DBEAFE',
                },
            },
            fontFamily: {
                display: ['"Inter Tight"', '"Manrope"', 'Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                body: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
            },
            boxShadow: {
                'card-sm': '0 12px 30px -22px rgba(15, 23, 42, 0.22)',
                card: '0 22px 60px -30px rgba(15, 23, 42, 0.18)',
                'card-lg': '0 34px 90px -42px rgba(30, 64, 175, 0.24)',
                soft: '0 16px 40px -20px rgba(29, 78, 216, 0.35)',
            },
            borderRadius: {
                '4xl': '2rem',
                '5xl': '2.5rem',
            },
            maxWidth: {
                shell: '96rem',
            },
            spacing: {
                18: '4.5rem',
                22: '5.5rem',
                26: '6.5rem',
                30: '7.5rem',
            },
            letterSpacing: {
                tightest: '-0.04em',
            },
        },
    },
    plugins: [],
};
