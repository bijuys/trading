import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',
    content: [
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
    ],
    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
                mono: ['"JetBrains Mono"', ...defaultTheme.fontFamily.mono],
            },
            colors: {
                brand: {
                    50: '#eff4ff', 100: '#dbe6fe', 200: '#bfd3fe', 300: '#93b4fd', 400: '#608dfa',
                    500: '#3b66f5', 600: '#2549ea', 700: '#1d37d7', 800: '#1e2fae', 900: '#1e2d89', 950: '#161d53',
                },
                ink: { 900: '#0b0d12', 800: '#11141b', 700: '#181c25', 600: '#232836' },
                up: '#059669',
                down: '#dc2626',
            },
            boxShadow: {
                card: '0 1px 2px rgba(16,24,40,.04), 0 1px 3px rgba(16,24,40,.06)',
            },
        },
    },
    plugins: [forms],
};
