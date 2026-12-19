import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter', 'Figtree', ...defaultTheme.fontFamily.sans],
                display: ['"Playfair Display"', 'Georgia', '"Times New Roman"', 'serif'],
            },
            colors: {
                // Design C — White Premium Navy. The legacy `medical` scale is
                // remapped to the navy scale so every existing view inherits
                // the new identity without markup churn.
                navy: {
                    50: '#F4F7FB', 100: '#E6EDF5', 200: '#C7D5E6', 300: '#9DB4D0',
                    400: '#6E8DB4', 500: '#43688F', 600: '#274E73', 700: '#1A3B5D',
                    800: '#122C47', 900: '#0F2A4A', 950: '#0A1E36',
                },
                medical: {
                    50: '#F4F7FB', 100: '#E6EDF5', 200: '#C7D5E6', 300: '#9DB4D0',
                    400: '#6E8DB4', 500: '#43688F', 600: '#274E73', 700: '#1A3B5D',
                    800: '#122C47', 900: '#0F2A4A', 950: '#0A1E36',
                },
                tealmed: {
                    50: '#f0fdfa', 100: '#ccfbf1', 200: '#99f6e4', 300: '#5eead4',
                    400: '#2dd4bf', 500: '#14b8a6', 600: '#0d9488', 700: '#0f766e',
                    800: '#115e59', 900: '#134e4a', 950: '#042f2e',
                },
            },
            boxShadow: {
                card: '0 1px 2px rgba(15, 42, 74, 0.05), 0 12px 32px -16px rgba(15, 42, 74, 0.14)',
                soft: '0 24px 48px -24px rgba(15, 42, 74, 0.35)',
                lift: '0 18px 40px -18px rgba(15, 42, 74, 0.28)',
            },
            letterSpacing: {
                eyebrow: '0.22em',
            },
        },
    },

    plugins: [forms],
};
